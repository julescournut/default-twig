<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace BackOfficeDefaultTwigBundle\Tests\Http;

use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Domain\Credit\Service\OutstandingCalculator;
use Thelia\Model\Admin;
use Thelia\Model\AdminLogQuery;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Customer;
use Thelia\Model\Map\OrderSettlementTableMap;
use Thelia\Model\Map\OrderTableMap;
use Thelia\Model\Order;
use Thelia\Model\OrderQuery;
use Thelia\Model\OrderSettlementQuery;
use Thelia\Model\OrderStatus;
use Thelia\Model\OrderStatusQuery;
use Thelia\Model\TradeTerms;
use Thelia\Model\TradeTermsAssignment;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The settlements of the back office: entering what a customer paid on an order, from the sheet of the
 * order and from the account of the customer, and cancelling one with its reason.
 */
final class SettlementBackOfficeTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);

        $this->factory = new FixtureFactory($this->getPropelConnection());
        $this->admin = $this->factory->admin();
        $this->admin->eraseCredentials();
        $this->injector->setAdmin($this->admin);
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testAPartialSettlementThenTheBalanceBringTheOutstandingToZeroAndTheOrderToPaid(): void
    {
        [$customer, $order] = $this->customerWithOrder('800');
        $token = $this->sessionToken($order);

        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'amount' => '300', 'paid_at' => $this->today(), 'method' => 'Bank transfer', 'reference' => 'VIR-1', 'note' => 'first part']);

        $settlement = OrderSettlementQuery::create()->filterByOrderId($order->getId())->findOne();
        self::assertNotNull($settlement, 'The settlement is in the database.');
        self::assertSame('300.000000', $settlement->getAmount());
        self::assertSame('Bank transfer', $settlement->getMethod());
        self::assertSame('VIR-1', $settlement->getReference());
        self::assertSame($this->admin->getLogin(), $settlement->getAdminLogin(), 'The settlement keeps its author.');
        self::assertSame('500.000000', $this->outstanding($customer), 'The partial settlement comes off the outstanding.');
        self::assertFalse($this->isPaid($order), 'The order stays unpaid while a balance is left.');
        self::assertTrue($this->client->getResponse()->isRedirect('/admin/order/update/'.$order->getId()), 'The sheet of the order opens again.');

        $crawler = $this->client->request('GET', '/admin/order/update/'.$order->getId());
        self::assertSame('500', $this->digitsBeforeCents($crawler->filter('[data-testid="order-settlements-balance"]')->text()));
        self::assertCount(1, $crawler->filter('[data-testid="settlement-'.$settlement->getId().'"]'));

        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'amount' => '500,00', 'paid_at' => $this->today(), 'method' => 'Cheque']);

        self::assertSame('0.000000', $this->outstanding($customer), 'The balance brings the outstanding to zero.');
        self::assertTrue($this->isPaid($order), 'The order is paid once its balance is nil.');
        $crawler = $this->client->request('GET', '/admin/order/update/'.$order->getId());
        self::assertCount(0, $crawler->filter('[data-testid="order-settle-open"]'), 'A settled order offers no more settlement.');
    }

    public function testASettlementAboveTheBalanceIsRefusedWithAMessageAndNothingIsWritten(): void
    {
        [$customer, $order] = $this->customerWithOrder('800');
        $token = $this->sessionToken($order);

        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'amount' => '800.01', 'paid_at' => $this->today(), 'method' => 'Cheque']);
        $crawler = $this->client->followRedirect();

        self::assertSame(0, OrderSettlementQuery::create()->filterByOrderId($order->getId())->count(), 'Nothing was written.');
        self::assertSame('800.000000', $this->outstanding($customer));
        self::assertStringContainsString('exceeds what is left to settle', $crawler->filter('.alert-danger')->text(), 'The refusal of the rules is shown, not a server error.');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    public function testWhatIsNotASettlementIsRefused(): void
    {
        [, $order] = $this->customerWithOrder('800');
        $token = $this->sessionToken($order);
        $valid = ['_token' => $token, 'amount' => '10', 'paid_at' => $this->today(), 'method' => 'Cheque'];

        foreach ([
            ['amount' => '0'],
            ['amount' => '-5'],
            ['amount' => 'abc'],
            ['amount' => ''],
            ['paid_at' => '2026-02-30'],
            ['paid_at' => 'yesterday'],
            ['paid_at' => (new \DateTimeImmutable('+3 days'))->format('Y-m-d')],
            ['method' => ''],
            ['method' => str_repeat('x', 101)],
        ] as $wrong) {
            $this->client->request('POST', $this->recordUrl($order), $wrong + $valid);
        }
        $this->client->request('POST', '/admin/credit/orders/999999/settlements', $valid);
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());

        self::assertSame(0, OrderSettlementQuery::create()->filterByOrderId($order->getId())->count());
    }

    public function testASettlementOnACancelledOrderIsRefused(): void
    {
        [$customer, $order] = $this->customerWithOrder('800');
        $order->setStatusId(OrderStatusQuery::create()->findOneByCode(OrderStatus::CODE_CANCELED)->getId())->save($this->getPropelConnection());
        $token = $this->sessionToken($order);

        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'amount' => '10', 'paid_at' => $this->today(), 'method' => 'Cheque']);

        self::assertSame(0, OrderSettlementQuery::create()->filterByOrderId($order->getId())->count());
        self::assertNotNull($customer->getId());
    }

    public function testTheNoteIsCleanedWhenWrittenAndEscapedWhenShown(): void
    {
        [, $order] = $this->customerWithOrder('800');
        $token = $this->sessionToken($order);

        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'amount' => '10', 'paid_at' => $this->today(), 'method' => 'Cheque', 'note' => '<b>paid</b> <script>alert(1)</script> & co']);

        $settlement = OrderSettlementQuery::create()->filterByOrderId($order->getId())->findOne();
        self::assertNotNull($settlement);
        self::assertStringNotContainsString('<', (string) $settlement->getNote(), 'The tags are stripped by the service.');
        $html = $this->client->request('GET', '/admin/order/update/'.$order->getId())->filter('[data-testid="order-settlements"]')->html();
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&amp; co', $html, 'What is left of the note is escaped.');
    }

    public function testANoteStoredWithMarkupIsEscapedOnTheOrder(): void
    {
        [, $order] = $this->customerWithOrder('800');
        (new \Thelia\Model\OrderSettlement())
            ->setOrderId($order->getId())->setAmount('10')->setCurrencyId($order->getCurrencyId())
            ->setPaidAt(new \DateTimeImmutable('2026-06-01'))->setMethod('Cheque')->setNote('<script>alert(1)</script>')
            ->setAdminId($this->admin->getId())->setAdminLogin($this->admin->getLogin())
            ->save($this->getPropelConnection());

        $html = $this->client->request('GET', '/admin/order/update/'.$order->getId())->filter('[data-testid="order-settlements"]')->html();

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testASettlementIsCancelledWithItsReasonAndTheOrderOwesAgain(): void
    {
        [$customer, $order] = $this->customerWithOrder('800');
        $token = $this->sessionToken($order);
        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'amount' => '300', 'paid_at' => $this->today(), 'method' => 'Cheque']);
        $settlement = OrderSettlementQuery::create()->filterByOrderId($order->getId())->findOne();
        $cancelUrl = '/admin/credit/settlements/'.$settlement->getId().'/cancel';

        $this->client->request('POST', $cancelUrl, ['_token' => $token, 'reason' => '   ']);
        OrderSettlementTableMap::clearInstancePool();
        self::assertNull(OrderSettlementQuery::create()->findPk($settlement->getId())->getCancelledAt(), 'A cancellation needs its reason.');

        $this->client->request('POST', $cancelUrl, ['_token' => $token, 'reason' => 'entered twice']);
        OrderSettlementTableMap::clearInstancePool();
        $stored = OrderSettlementQuery::create()->findPk($settlement->getId());
        self::assertNotNull($stored, 'A settlement is never deleted.');
        self::assertNotNull($stored->getCancelledAt());
        self::assertSame('entered twice', $stored->getCancelReason());
        self::assertSame($this->admin->getId(), $stored->getCancelledByAdminId());
        self::assertSame('800.000000', $this->outstanding($customer), 'The order owes again.');

        $crawler = $this->client->request('GET', '/admin/order/update/'.$order->getId());
        self::assertCount(1, $crawler->filter('[data-testid="settlement-'.$settlement->getId().'"][data-cancelled="1"]'), 'The cancelled settlement stays visible, struck through.');
        self::assertCount(0, $crawler->filter('[data-testid="settlement-'.$settlement->getId().'-cancel-open"]'), 'A cancelled settlement is not cancelled twice.');

        $this->client->request('POST', $cancelUrl, ['_token' => $token, 'reason' => 'again']);
        OrderSettlementTableMap::clearInstancePool();
        self::assertSame('entered twice', OrderSettlementQuery::create()->findPk($settlement->getId())->getCancelReason(), 'A second cancellation changes nothing.');
    }

    public function testEveryFinancialWriteIsInTheAdminLogWithItsAuthor(): void
    {
        [, $order] = $this->customerWithOrder('800');
        $token = $this->sessionToken($order);
        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'amount' => '300', 'paid_at' => $this->today(), 'method' => 'Cheque', 'reference' => 'CHQ-9']);
        $settlement = OrderSettlementQuery::create()->filterByOrderId($order->getId())->findOne();
        $this->client->request('POST', '/admin/credit/settlements/'.$settlement->getId().'/cancel', ['_token' => $token, 'reason' => 'bounced']);

        $entered = AdminLogQuery::create()->filterByResource(AdminResources::CUSTOMER_CREDIT)->filterByMessage('%entered on the order '.$order->getId().'%', Criteria::LIKE)->findOne();
        self::assertNotNull($entered, 'The entry is logged.');
        self::assertSame($this->admin->getLogin(), $entered->getAdminLogin());
        self::assertStringContainsString('CHQ-9', (string) $entered->getMessage());
        $cancelled = AdminLogQuery::create()->filterByResource(AdminResources::CUSTOMER_CREDIT)->filterByMessage('%cancelled: bounced%', Criteria::LIKE)->findOne();
        self::assertNotNull($cancelled, 'The cancellation is logged.');
        self::assertSame($this->admin->getLogin(), $cancelled->getAdminLogin());
    }

    public function testASettlementIsEnteredFromTheAccountAndTheAnswerLandsThere(): void
    {
        [$customer, $order] = $this->customerWithOrder('800');
        $accountUrl = '/admin/customer/'.$customer->getId().'/account';
        $crawler = $this->client->request('GET', $accountUrl);
        self::assertCount(1, $crawler->filter('[data-testid="account-settle-'.$order->getId().'-form"]'), 'The account offers the entry on each order.');
        self::assertSame('800', $crawler->filter('[data-testid="account-settle-'.$order->getId().'-amount"]')->attr('value'), 'The whole balance is proposed.');
        $token = $this->sessionToken($order);

        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'return' => 'account', 'amount' => '300', 'paid_at' => $this->today(), 'method' => 'Cheque']);
        self::assertTrue($this->client->getResponse()->isRedirect($accountUrl));
        $crawler = $this->client->request('GET', $accountUrl);
        self::assertSame('500', $this->digitsBeforeCents($crawler->filter('[data-testid="account-order-'.$order->getId().'"] [data-testid="account-order-balance"]')->text()));
        self::assertCount(1, $crawler->filter('[data-testid="account-settlements"] tbody tr'));

        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'return' => 'https://evil.example/', 'amount' => '1', 'paid_at' => $this->today(), 'method' => 'Cheque']);
        self::assertTrue($this->client->getResponse()->isRedirect('/admin/order/update/'.$order->getId()), 'The screen to come back to is one of two known ones.');
    }

    public function testAnAdministratorWithoutTheRightToUpdateTheCreditCannotEnterOrCancelASettlement(): void
    {
        [$customer, $order] = $this->customerWithOrder('800');
        $token = $this->sessionToken($order);
        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'amount' => '100', 'paid_at' => $this->today(), 'method' => 'Cheque']);
        $settlement = OrderSettlementQuery::create()->filterByOrderId($order->getId())->findOne();
        $writes = [
            ['POST', $this->recordUrl($order), ['_token' => $token, 'amount' => '50', 'paid_at' => $this->today(), 'method' => 'Cheque']],
            ['POST', '/admin/credit/settlements/'.$settlement->getId().'/cancel', ['_token' => $token, 'reason' => 'no']],
        ];

        foreach ([
            'no right on the credit' => [AdminResources::ORDER => [AccessManager::VIEW, AccessManager::UPDATE], AdminResources::CUSTOMER => [AccessManager::VIEW, AccessManager::UPDATE]],
            'only the right to view the credit' => [AdminResources::CUSTOMER_CREDIT => [AccessManager::VIEW], AdminResources::ORDER => [AccessManager::VIEW, AccessManager::UPDATE]],
        ] as $case => $grants) {
            $restricted = $this->factory->restrictedAdmin($grants);
            $restricted->eraseCredentials();
            $this->injector->setAdmin($restricted);
            foreach ($writes as [$method, $url, $payload]) {
                $this->client->request($method, $url, $payload);
                self::assertSame(403, $this->client->getResponse()->getStatusCode(), $case.': '.$url);
            }
        }

        self::assertSame(1, OrderSettlementQuery::create()->filterByOrderId($order->getId())->count(), 'Nothing was entered.');
        OrderSettlementTableMap::clearInstancePool();
        self::assertNull(OrderSettlementQuery::create()->findPk($settlement->getId())->getCancelledAt(), 'Nothing was cancelled.');

        // The sheet of the order shows the block to the right to view and the forms to the right to update only.
        $viewer = $this->factory->restrictedAdmin([AdminResources::CUSTOMER_CREDIT => [AccessManager::VIEW], AdminResources::ORDER => [AccessManager::VIEW]]);
        $viewer->eraseCredentials();
        $this->injector->setAdmin($viewer);
        $crawler = $this->client->request('GET', '/admin/order/update/'.$order->getId());
        self::assertCount(1, $crawler->filter('[data-testid="order-settlements"]'));
        self::assertCount(0, $crawler->filter('[data-testid="order-settle-form"]'));
        self::assertCount(0, $crawler->filter('[data-testid="settlement-'.$settlement->getId().'-cancel-open"]'));

        $blind = $this->factory->restrictedAdmin([AdminResources::ORDER => [AccessManager::VIEW]]);
        $blind->eraseCredentials();
        $this->injector->setAdmin($blind);
        $crawler = $this->client->request('GET', '/admin/order/update/'.$order->getId());
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertCount(0, $crawler->filter('[data-testid="order-settlements"]'), 'Without the right to view the credit the order shows no settlement.');
        self::assertNotNull($customer->getId());
    }

    public function testEveryWriteIsRefusedWithoutTheToken(): void
    {
        [, $order] = $this->customerWithOrder('800');
        $token = $this->sessionToken($order);
        $this->client->request('POST', $this->recordUrl($order), ['_token' => $token, 'amount' => '100', 'paid_at' => $this->today(), 'method' => 'Cheque']);
        $settlement = OrderSettlementQuery::create()->filterByOrderId($order->getId())->findOne();
        $writes = [
            $this->recordUrl($order) => ['amount' => '50', 'paid_at' => $this->today(), 'method' => 'Cheque'],
            '/admin/credit/settlements/'.$settlement->getId().'/cancel' => ['reason' => 'forged'],
        ];

        foreach ($writes as $url => $payload) {
            $this->client->request('POST', $url, $payload + ['_token' => 'not-the-token']);
            $this->client->request('POST', $url.'?_token='.$token, $payload);
            $this->client->request('POST', $url, $payload);
        }

        self::assertSame(1, OrderSettlementQuery::create()->filterByOrderId($order->getId())->count());
        OrderSettlementTableMap::clearInstancePool();
        self::assertNull(OrderSettlementQuery::create()->findPk($settlement->getId())->getCancelledAt());
    }

    public function testAWriteAnsweredToAGetIsNotAServerError(): void
    {
        [, $order] = $this->customerWithOrder('800');
        foreach ([$this->recordUrl($order), '/admin/credit/settlements/1/cancel'] as $url) {
            $this->client->request('GET', $url);
            self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), 'GET '.$url);
        }
    }

    public function testAnOrderNotCountedInAnOutstandingHasNoSettlementBlock(): void
    {
        $customer = $this->factory->customer($this->factory->customerTitle());
        $order = $this->factory->order($customer);
        $this->factory->orderProduct($order, ['price' => '50', 'promoPrice' => '50']);

        $crawler = $this->client->request('GET', '/admin/order/update/'.$order->getId());

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertCount(0, $crawler->filter('[data-testid="order-settlements"]'));
    }

    private function recordUrl(Order $order): string
    {
        return '/admin/credit/orders/'.$order->getId().'/settlements';
    }

    private function today(): string
    {
        return (new \DateTimeImmutable('today'))->format('Y-m-d');
    }

    private function sessionToken(Order $order): string
    {
        $html = (string) $this->client->request('GET', '/admin/order/update/'.$order->getId())->html();
        self::assertSame(1, preg_match('/<meta name="bo-token" content="([^"]+)"/', $html, $matches), 'The page renders the back-office token.');

        return $matches[1];
    }

    private function digitsBeforeCents(string $shown): string
    {
        return preg_replace('/\D/u', '', preg_replace('/[.,]\d{2}\D*$/u', '', trim($shown)) ?? '') ?? '';
    }

    private function outstanding(Customer $customer): string
    {
        return $this->getService(OutstandingCalculator::class)->outstandingWithoutMemo((int) $customer->getId());
    }

    private function isPaid(Order $order): bool
    {
        OrderTableMap::clearInstancePool();

        return (int) OrderStatusQuery::getPaidStatus()->getId() === (int) OrderQuery::create()->findPk($order->getId())->getStatusId();
    }

    /**
     * @return array{Customer, Order}
     */
    private function customerWithOrder(string $price): array
    {
        $customer = $this->factory->customer($this->factory->customerTitle());
        $customer->setEnable(1)->save($this->getPropelConnection());
        $terms = new TradeTerms();
        $terms->setCode('settle-'.$customer->getId())->setCreditLimit('5000')->setLocale('en_US')->setTitle('settle');
        $terms->save($this->getPropelConnection());
        (new TradeTermsAssignment())->setTradeTermsId($terms->getId())->setCustomerId($customer->getId())->save($this->getPropelConnection());
        $order = $this->factory->order($customer);
        $this->factory->orderProduct($order, ['price' => $price, 'promoPrice' => $price]);
        $order->setOutstanding(1)->save($this->getPropelConnection());

        return [$customer, $order];
    }
}
