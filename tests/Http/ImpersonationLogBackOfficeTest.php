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
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Domain\DataTransfer\Export\Type\ImpersonationLogExport;
use Thelia\Domain\Sales\Service\PortfolioResolver;
use Thelia\Model\Admin;
use Thelia\Model\AdminLogQuery;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Customer;
use Thelia\Model\Export;
use Thelia\Model\ExportCategoryQuery;
use Thelia\Model\ExportQuery;
use Thelia\Model\ImpersonationLog;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The impersonation log screen: the times an administrator acted on behalf of a customer, the latest
 * first, filtered by administrator, customer and period, opened only with the right on the log; and the
 * sales representative shown on the order sheet.
 */
final class ImpersonationLogBackOfficeTest extends WebIntegrationTestCase
{
    private const URL = '/admin/configuration/impersonation-log';

    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    private Admin $rep;

    private Admin $otherRep;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $this->factory = new FixtureFactory($this->getPropelConnection());

        $this->rep = $this->factory->admin(['firstname' => 'Rita', 'lastname' => 'Rep']);
        $this->otherRep = $this->factory->admin();
        $this->loginAs($this->factory->admin());
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheScreenIsOnlyOpenToTheLogRightAndTheMenuFollowsIt(): void
    {
        $this->loginAs($this->factory->restrictedAdmin([AdminResources::CUSTOMER => [AccessManager::VIEW], AdminResources::CONFIG => [AccessManager::VIEW]]));
        $this->client->request('GET', self::URL);
        self::assertSame(403, $this->client->getResponse()->getStatusCode(), 'Without the right on the log.');

        $crawler = $this->client->request('GET', '/admin/configuration');
        self::assertStringNotContainsString(self::URL, $crawler->html(), 'The menu does not offer what the administrator may not open.');

        $this->loginAs($this->factory->restrictedAdmin([AdminResources::CUSTOMER_IMPERSONATION_LOG => [AccessManager::VIEW]]));
        $this->client->request('GET', self::URL);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), 'With the right on the log.');
    }

    public function testTheListShowsTheLatestFirstWithTheLoginKeptInTheLogAndTheCustomerLinked(): void
    {
        $customer = $this->customer('Alba', 'Quillfeather');
        $old = $this->log($this->rep, $customer, '2026-03-01 10:00:00', 'resumed');
        $recent = $this->log($this->rep, $customer, '2026-03-05 10:00:00');
        // The administrator is gone since: the log still names them.
        $deleted = $this->log($this->rep, $customer, '2026-03-03 10:00:00', 'revoked');
        $deleted->setAdminId(2147000001)->setAdminLogin('gone-rep')->save();

        $crawler = $this->client->request('GET', self::URL.'?customer_id='.$customer->getId());

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $rows = $crawler->filter('[data-testid="impersonation-log-page"] tbody tr');
        self::assertCount(3, $rows);
        self::assertStringContainsString($this->rep->getLogin(), $rows->eq(0)->text(), 'The latest start comes first.');
        self::assertStringContainsString('gone-rep', $rows->eq(1)->text(), 'The login of a deleted administrator comes from the log.');
        self::assertStringContainsString($this->rep->getLogin(), $rows->eq(2)->text());
        $link = $rows->eq(0)->filter('a[data-testid="bo-customer-name-link"]');
        self::assertSame('Alba Quillfeather', trim($link->text()));
        self::assertStringContainsString('customer_id='.$customer->getId(), (string) $link->attr('href'), 'The name opens the customer sheet.');
        self::assertStringContainsString('Running', $rows->eq(0)->text(), 'A running impersonation has no end reason.');
        self::assertStringContainsString('3 impersonation(s)', $crawler->filter('[data-testid="impersonation-log-summary"]')->text());
    }

    public function testTheFiltersNarrowTheAdministratorTheCustomerAndThePeriod(): void
    {
        $first = $this->customer('Alba', 'Quillfeather');
        $second = $this->customer('Boris', 'Quillfeather');
        $this->log($this->rep, $first, '2026-03-01 10:00:00');
        $this->log($this->rep, $second, '2026-03-15 10:00:00');
        $this->log($this->otherRep, $first, '2026-03-20 23:00:00');
        $count = fn (string $query): int => $this->client->request('GET', self::URL.$query)->filter('[data-testid="impersonation-log-page"] tbody tr')->count();
        $mine = '?admin_id='.$this->rep->getId();

        self::assertSame(2, $count($mine), 'By sales representative.');
        self::assertSame(1, $count($mine.'&customer_id='.$second->getId()), 'By customer.');
        self::assertSame(1, $count($mine.'&from=2026-03-10'), 'From a day.');
        self::assertSame(1, $count($mine.'&to=2026-03-01'), 'Until a day, that day included.');
        self::assertSame(1, $count($mine.'&from=2026-03-10&to=2026-03-15'), 'In a period.');
        self::assertSame(2, $count($mine.'&from=nonsense'), 'A date that cannot be read is left out.');
        self::assertSame(1, $count('?admin_id='.$this->otherRep->getId().'&to=2026-03-20'), 'The last day of the period is included.');

        $crawler = $this->client->request('GET', self::URL.'?customer_search=Quillfeather');
        self::assertCount(1, $crawler->filter('[data-testid="impersonation-log-customer-pick-'.$first->getId().'"]'), 'A customer is found by a bounded search.');
        $crawler = $this->client->request('GET', self::URL.'?customer_search=Qu');
        self::assertCount(0, $crawler->filter('[data-testid="impersonation-log-customer-results"]'), 'A term that is too short finds nothing.');
    }

    public function testASalesRepReadsTheirOwnImpersonationsOnly(): void
    {
        $customer = $this->customer('Alba', 'Quillfeather');
        $this->log($this->rep, $customer, '2026-03-01 10:00:00');
        $this->log($this->otherRep, $customer, '2026-03-02 10:00:00');
        $rep = $this->factory->restrictedAdmin([AdminResources::CUSTOMER_IMPERSONATION_LOG => [AccessManager::VIEW]]);
        $rep->setIsSalesRep(1)->save($this->getPropelConnection());
        $this->log($rep, $customer, '2026-03-03 10:00:00');
        $this->getService(PortfolioResolver::class)->reset();
        $this->loginAs($rep);

        foreach (['', '?admin_id='.$this->otherRep->getId()] as $query) {
            $crawler = $this->client->request('GET', self::URL.$query);

            self::assertSame(200, $this->client->getResponse()->getStatusCode());
            // A line of the log links its customer; the empty table has a single line with no link.
            $rows = $crawler->filter('[data-testid="impersonation-log-page"] tbody tr a[data-testid="bo-customer-name-link"]');
            self::assertCount('' === $query ? 1 : 0, $rows, $query.': the lines of the other administrators are not theirs to read.');
            self::assertStringNotContainsString($this->otherRep->getLogin(), $crawler->filter('main')->html(), $query.': not even in the choice of administrators.');
        }
    }

    public function testTheListIsPaginatedInTheDatabase(): void
    {
        $customer = $this->customer();
        foreach (range(0, 25) as $minute) {
            $this->log($this->rep, $customer, '2026-03-01 10:'.str_pad((string) $minute, 2, '0', \STR_PAD_LEFT).':00');
        }
        $url = self::URL.'?admin_id='.$this->rep->getId();

        $first = $this->client->request('GET', $url);
        self::assertCount(25, $first->filter('[data-testid="impersonation-log-page"] tbody tr'));
        self::assertStringContainsString('26 impersonation(s)', $first->filter('[data-testid="impersonation-log-summary"]')->text());
        self::assertCount(1, $first->filter('[data-testid="impersonation-log-pagination"]'));
        self::assertCount(1, $this->client->request('GET', $url.'&page=2')->filter('[data-testid="impersonation-log-page"] tbody tr'));
    }

    public function testTheExportOfTheScreenTakesItsFiltersIsRestrictedAndLogged(): void
    {
        $export = ExportQuery::create()->filterByHandleClass(ImpersonationLogExport::class)->findOne() ?? $this->register();
        $customer = $this->customer();
        $this->log($this->rep, $customer, '2026-03-01 10:00:00');
        $this->log($this->otherRep, $customer, '2026-03-02 10:00:00');

        // Without the right on the log, the export is neither listed nor opened.
        $this->loginAs($this->factory->restrictedAdmin([AdminResources::EXPORT => [AccessManager::VIEW]]));
        $this->client->request('GET', '/admin/export/'.$export->getId());
        self::assertSame(403, $this->client->getResponse()->getStatusCode());

        $admin = $this->factory->restrictedAdmin([AdminResources::EXPORT => [AccessManager::VIEW], AdminResources::CUSTOMER_IMPERSONATION_LOG => [AccessManager::VIEW]]);
        $this->loginAs($admin);
        $screen = $this->client->request('GET', self::URL.'?admin_id='.$this->rep->getId());
        $form = $this->client->request('GET', $screen->filter('[data-testid="impersonation-log-export"]')->link()->getUri());
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame(1, preg_match('/name="_token" value="([^"]+)"/', (string) $form->html(), $matches));

        $this->client->request('POST', $form->filter('form[data-testid="export-form"]')->attr('action'), [
            '_token' => $matches[1],
            'serializer' => 'thelia.csv',
            'language' => (string) LangQuery::create()->findOneByByDefault(1)->getId(),
            'filters' => [ImpersonationLogExport::FILTER_ADMIN => (string) $this->rep->getId()],
        ]);
        $response = $this->client->getResponse();
        self::assertInstanceOf(BinaryFileResponse::class, $response, 'The file is served: '.$response->getStatusCode());
        $file = (string) file_get_contents($response->getFile()->getPathname());
        self::assertStringContainsString($this->rep->getLogin(), $file);
        self::assertStringNotContainsString($this->otherRep->getLogin(), $file, 'The export carries the filters of the screen.');

        $log = AdminLogQuery::create()->filterByResource(AdminResources::CUSTOMER_IMPERSONATION_LOG)->filterByMessage('Export %launched%', Criteria::LIKE)->findOne();
        self::assertNotNull($log, 'The launch is in the admin log.');
        self::assertSame($admin->getLogin(), $log->getAdminLogin());
    }

    public function testTheOrderSheetShowsTheSalesRepresentativeWhoPlacedTheOrderOnlyWhenThereIsOne(): void
    {
        $customer = $this->customer();
        $byRep = $this->factory->order($customer);
        $byRep->setPlacedByAdminId($this->rep->getId())->save($this->getPropelConnection());
        $byDeleted = $this->factory->order($customer);
        $byDeleted->setPlacedByAdminId(2147000002)->save($this->getPropelConnection());
        $byCustomer = $this->factory->order($customer);

        $crawler = $this->client->request('GET', '/admin/order/update/'.$byRep->getId());
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame('Placed by: Rita Rep', preg_replace('/\s+/', ' ', trim($crawler->filter('[data-testid="order-placed-by"]')->text())));

        $crawler = $this->client->request('GET', '/admin/order/update/'.$byDeleted->getId());
        self::assertStringContainsString('Deleted administrator #2147000002', $crawler->filter('[data-testid="order-placed-by"]')->text());

        $crawler = $this->client->request('GET', '/admin/order/update/'.$byCustomer->getId());
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertCount(0, $crawler->filter('[data-testid="order-placed-by"]'), 'An order the customer placed names no one.');
    }

    private function loginAs(Admin $admin): void
    {
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    private function customer(string $firstname = 'John', string $lastname = 'Doe'): Customer
    {
        $customer = $this->factory->customer($this->factory->customerTitle(), ['firstname' => $firstname, 'lastname' => $lastname]);
        $customer->setEnable(1)->save($this->getPropelConnection());

        return $customer;
    }

    private function log(Admin $admin, Customer $customer, string $startedAt, ?string $endReason = null): ImpersonationLog
    {
        $log = (new ImpersonationLog())
            ->setAdminId($admin->getId())
            ->setAdminLogin($admin->getLogin())
            ->setCustomerId($customer->getId())
            ->setTokenFingerprint(hash('sha256', uniqid('', true)))
            ->setStartedAt(new \DateTimeImmutable($startedAt))
            ->setEndReason($endReason);
        $log->save($this->getPropelConnection());

        return $log;
    }

    private function register(): Export
    {
        $export = new Export();
        $export
            ->setRef('thelia.export.impersonation_log')
            ->setHandleClass(ImpersonationLogExport::class)
            ->setExportCategoryId(ExportCategoryQuery::create()->findOneByRef('thelia.export.customer')->getId())
            ->setPosition(99)
            ->setLocale('en_US')->setTitle('Impersonation log')->setDescription('The impersonations.')
            ->save($this->getPropelConnection());

        return $export;
    }
}
