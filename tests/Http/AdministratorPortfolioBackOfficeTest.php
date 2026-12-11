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

use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Domain\Company\CompanyFacade;
use Thelia\Domain\Company\DTO\CompanyData;
use Thelia\Domain\Sales\Service\SalesRepPortfolioManager;
use Thelia\Model\Admin;
use Thelia\Model\AdminQuery;
use Thelia\Model\Company;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Customer;
use Thelia\Model\Map\AdminTableMap;
use Thelia\Model\SalesRepPortfolioQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The portfolio tab of an administrator: the sales representative marker, the assignments and
 * what writes them, the token every write needs, the right of the administrators, and the
 * customer search, which never lists the directory.
 */
final class AdministratorPortfolioBackOfficeTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    private SalesRepPortfolioManager $manager;

    private Admin $representative;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);

        $this->factory = new FixtureFactory($this->getPropelConnection());
        $this->manager = $this->getService(SalesRepPortfolioManager::class);

        $admin = $this->factory->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);

        $this->representative = $this->factory->admin();
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheTabAnswersAndStartsEmptyWithTheMarkerOff(): void
    {
        $crawler = $this->client->request('GET', $this->url());

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('[data-testid="portfolio-assignments"]'));
        self::assertSame('No', trim($crawler->filter('[data-testid="portfolio-marker-state"]')->text()));
        self::assertCount(1, $crawler->filter('[data-testid="portfolio-group-form"]'), 'An administrator who can update sees the forms.');
    }

    public function testTheTabOfAnAdministratorThatDoesNotExistIsAMissingPage(): void
    {
        $this->client->request('GET', '/admin/configuration/administrators/999999/portfolio');

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    public function testTheMarkerIsTurnedOnThenOff(): void
    {
        $token = $this->token();

        $this->client->request('POST', $this->url('/mark'), ['_token' => $token, 'is_sales_rep' => '1']);
        self::assertTrue($this->client->getResponse()->isRedirect($this->url()), 'The administrator lands back on the tab.');
        self::assertTrue($this->isMarked());
        self::assertSame('Yes', trim($this->client->followRedirect()->filter('[data-testid="portfolio-marker-state"]')->text()));

        $this->client->request('POST', $this->url('/mark'), ['_token' => $token, 'is_sales_rep' => '0']);
        self::assertFalse($this->isMarked());
    }

    public function testACustomerGroupAndACompanyAreAssignedOnceAndShownByName(): void
    {
        $group = $this->factory->customerGroup(title: 'Wholesale portfolio');
        $company = $this->company('Acme Portfolio');
        $token = $this->token();

        foreach ([1, 2] as $_) {
            $this->client->request('POST', $this->url('/customer-group'), ['_token' => $token, 'customer_group_id' => (string) $group->getId()]);
            $this->client->request('POST', $this->url('/company'), ['_token' => $token, 'company_id' => (string) $company->getId()]);
        }

        self::assertSame(1, SalesRepPortfolioQuery::create()->filterByAdminId($this->representative->getId())->filterByCustomerGroupId($group->getId())->count(), 'The group is assigned once.');
        self::assertSame(1, SalesRepPortfolioQuery::create()->filterByAdminId($this->representative->getId())->filterByCompanyId($company->getId())->count(), 'The company is assigned once.');

        $table = $this->client->request('GET', $this->url())->filter('[data-testid="portfolio-assignments"]')->text();
        self::assertStringContainsString('Wholesale portfolio', $table);
        self::assertStringContainsString('Acme Portfolio', $table);
    }

    public function testSeveralCustomersAreAssignedAtOnceAndOnlyOnce(): void
    {
        $first = $this->customer('Ada', 'Lovelace');
        $second = $this->customer('Alan', 'Turing');
        $token = $this->token();
        $ids = [(string) $first->getId(), (string) $second->getId()];

        $this->client->request('POST', $this->url('/customers'), ['_token' => $token, 'customer_ids' => $ids]);
        $this->client->request('POST', $this->url('/customers'), ['_token' => $token, 'customer_ids' => $ids]);

        self::assertSame(2, SalesRepPortfolioQuery::create()->filterByAdminId($this->representative->getId())->count(), 'Assigning the same list twice changes nothing.');
        $table = $this->client->request('GET', $this->url())->filter('[data-testid="portfolio-assignments"]')->text();
        self::assertStringContainsString('Ada Lovelace', $table);
        self::assertStringContainsString($second->getEmail(), $table);
    }

    public function testAnAssignmentIsRemovedButNotTheOneOfAnotherAdministrator(): void
    {
        $customer = $this->customer('Grace', 'Hopper');
        $other = $this->factory->admin();
        $this->manager->assignCustomers((int) $this->representative->getId(), [(int) $customer->getId()]);
        $this->manager->assignCustomers((int) $other->getId(), [(int) $customer->getId()]);
        $mine = $this->manager->assignments((int) $this->representative->getId())[0];
        $theirs = $this->manager->assignments((int) $other->getId())[0];
        $token = $this->token();

        $this->client->request('POST', $this->url('/unassign'), ['_token' => $token, 'assignment_id' => (string) $theirs->getId()]);
        self::assertSame(1, SalesRepPortfolioQuery::create()->filterByAdminId($other->getId())->count(), 'The assignment of another administrator stays.');

        $this->client->request('POST', $this->url('/unassign'), ['_token' => $token, 'assignment_id' => (string) $mine->getId()]);
        self::assertSame(0, SalesRepPortfolioQuery::create()->filterByAdminId($this->representative->getId())->count());
        self::assertSame(1, SalesRepPortfolioQuery::create()->filterByAdminId($other->getId())->count());
    }

    public function testNoWriteWorksWithoutTheToken(): void
    {
        $customer = $this->customer('Linus', 'Token');
        $group = $this->factory->customerGroup(title: 'No token group');
        $company = $this->company('No Token Co');
        $this->manager->assignCustomers((int) $this->representative->getId(), [(int) $customer->getId()]);
        $assignment = $this->manager->assignments((int) $this->representative->getId())[0];

        $writes = [
            '/mark' => ['is_sales_rep' => '1'],
            '/customers' => ['customer_ids' => [(string) $this->customer('Other', 'Customer')->getId()]],
            '/customer-group' => ['customer_group_id' => (string) $group->getId()],
            '/company' => ['company_id' => (string) $company->getId()],
            '/unassign' => ['assignment_id' => (string) $assignment->getId()],
        ];

        foreach ($writes as $path => $body) {
            $this->client->request('POST', $this->url($path), $body);
            self::assertTrue($this->client->getResponse()->isRedirect(), $path.' answers with a redirect.');
            $this->client->request('POST', $this->url($path), $body + ['_token' => 'not-the-token']);
        }

        self::assertFalse($this->isMarked(), 'The marker did not move.');
        self::assertSame([(int) $assignment->getId()], array_map(static fn ($row): int => (int) $row->getId(), $this->manager->assignments((int) $this->representative->getId())), 'Nothing was added, nothing was removed.');
    }

    public function testAWriteIsPostOnly(): void
    {
        foreach (['/mark', '/customers', '/customer-group', '/company', '/unassign'] as $path) {
            $this->client->request('GET', $this->url($path));
            self::assertSame(405, $this->client->getResponse()->getStatusCode(), $path);
        }
    }

    public function testAnUnknownIdIsRefusedWholeWithoutNamingAnyone(): void
    {
        $customer = $this->customer('Secret', 'Surname');
        $token = $this->token();

        $this->client->request('POST', $this->url('/customers'), ['_token' => $token, 'customer_ids' => [(string) $customer->getId(), '99999999']]);
        $crawler = $this->client->followRedirect();

        self::assertSame(0, SalesRepPortfolioQuery::create()->filterByAdminId($this->representative->getId())->count(), 'The list is assigned whole or not at all.');
        $flash = $crawler->filter('[data-testid="bo-flash-error"]');
        self::assertCount(1, $flash);
        self::assertStringNotContainsString('Secret', $flash->text());
        self::assertStringNotContainsString('Surname', $flash->text());
        self::assertStringNotContainsString($customer->getEmail(), $flash->text());

        foreach (['/customer-group' => ['customer_group_id' => '99999999'], '/company' => ['company_id' => '99999999']] as $path => $body) {
            $this->client->request('POST', $this->url($path), $body + ['_token' => $token]);
            self::assertCount(1, $this->client->followRedirect()->filter('[data-testid="bo-flash-error"]'), $path);
        }

        self::assertSame(0, SalesRepPortfolioQuery::create()->filterByAdminId($this->representative->getId())->count());
    }

    public function testAnAdministratorWhoCanOnlyViewReadsTheTabAndWritesNothing(): void
    {
        $customer = $this->customer('View', 'Only');
        $viewer = $this->factory->restrictedAdmin([AdminResources::ADMINISTRATOR => [AccessManager::VIEW]]);
        $viewer->eraseCredentials();
        $this->injector->setAdmin($viewer);

        $crawler = $this->client->request('GET', $this->url());
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertCount(0, $crawler->filter('[data-testid="portfolio-group-form"]'), 'The forms are not offered.');
        self::assertCount(0, $crawler->filter('[data-testid="portfolio-marker-form"]'));
        $token = (string) $crawler->filter('meta[name="bo-token"]')->attr('content');

        $this->client->request('POST', $this->url('/customers'), ['_token' => $token, 'customer_ids' => [(string) $customer->getId()]]);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        $this->client->request('POST', $this->url('/mark'), ['_token' => $token, 'is_sales_rep' => '1']);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        self::assertFalse($this->isMarked());
        self::assertSame(0, SalesRepPortfolioQuery::create()->filterByAdminId($this->representative->getId())->count());
    }

    public function testAnAdministratorWithoutTheRightOfTheAdministratorsIsRefused(): void
    {
        $other = $this->factory->restrictedAdmin([AdminResources::CUSTOMER => [AccessManager::VIEW, AccessManager::UPDATE]]);
        $other->eraseCredentials();
        $this->injector->setAdmin($other);

        $this->client->request('GET', $this->url());
        self::assertSame(403, $this->client->getResponse()->getStatusCode());

        $this->client->request('POST', $this->url('/mark'), ['is_sales_rep' => '1']);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        self::assertFalse($this->isMarked());
    }

    public function testTheCustomerSearchIsBounded(): void
    {
        for ($i = 1; $i <= 22; ++$i) {
            $this->customer('Bulk'.$i, 'Boundedfamily');
        }

        $none = $this->client->request('GET', $this->url());
        self::assertCount(0, $none->filter('[name="customer_ids[]"]'), 'Without a term the tab lists no customer.');

        $short = $this->client->request('GET', $this->url().'?customer_q=Bo');
        self::assertCount(0, $short->filter('[name="customer_ids[]"]'), 'A term under three characters answers nothing.');

        $found = $this->client->request('GET', $this->url().'?customer_q=Boundedfamily');
        self::assertCount(20, $found->filter('[name="customer_ids[]"]'), 'Twenty answers at most.');

        $company = $this->company('Zeta Bounded Co');
        $selector = '[data-testid="portfolio-company-'.$company->getId().'"]';
        self::assertCount(0, $this->client->request('GET', $this->url())->filter($selector), 'Without a term the tab lists no company.');
        self::assertCount(0, $this->client->request('GET', $this->url().'?company_q=Ze')->filter($selector), 'A company term under three characters answers nothing.');
        self::assertCount(1, $this->client->request('GET', $this->url().'?company_q=Zeta')->filter($selector));
    }

    public function testTheAssignmentsArePaged(): void
    {
        $ids = [];
        for ($i = 1; $i <= 21; ++$i) {
            $ids[] = (int) $this->customer('Paged'.$i, 'Pagedfamily')->getId();
        }
        $this->manager->assignCustomers((int) $this->representative->getId(), $ids);

        $first = $this->client->request('GET', $this->url());
        self::assertCount(20, $first->filter('[data-testid="portfolio-assignments"] tbody tr'));
        self::assertCount(1, $first->filter('[data-testid="portfolio-pagination"]'));

        $second = $this->client->request('GET', $this->url().'?page=2');
        self::assertCount(1, $second->filter('[data-testid="portfolio-assignments"] tbody tr'));
    }

    private function url(string $suffix = ''): string
    {
        return '/admin/configuration/administrators/'.$this->representative->getId().'/portfolio'.$suffix;
    }

    private function token(): string
    {
        $html = (string) $this->client->request('GET', $this->url())->html();
        self::assertSame(1, preg_match('/<meta name="bo-token" content="([^"]+)"/', $html, $matches), 'The page renders the back-office token.');

        return $matches[1];
    }

    private function isMarked(): bool
    {
        AdminTableMap::clearInstancePool();

        return 1 === (int) AdminQuery::create()->findPk($this->representative->getId())?->getIsSalesRep();
    }

    private function customer(string $firstname, string $lastname): Customer
    {
        $customer = $this->factory->customer($this->factory->customerTitle(), ['firstname' => $firstname, 'lastname' => $lastname]);
        $customer->setEnable(1)->save($this->getPropelConnection());

        return $customer;
    }

    private function company(string $name): Company
    {
        return $this->getService(CompanyFacade::class)->create(new CompanyData(name: $name));
    }
}
