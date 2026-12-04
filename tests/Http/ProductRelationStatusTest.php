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

use BackOfficeDefaultTwigBundle\BackOfficeDefaultTwigBundle;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Model\CurrencyQuery;
use Thelia\Model\Product;
use Thelia\Model\ProductAssociationType;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * A relation block tells an online product from an offline one, in the search
 * suggestions and in the table of the products already related. An offline
 * product is still offered: the status informs, it does not filter.
 */
final class ProductRelationStatusTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== BackOfficeDefaultTwigBundle::ACTIVE_TEMPLATE_NAME) {
            self::markTestSkipped(
                'The Twig back-office is not the active admin template of the test shop: its routes are not registered.',
            );
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $this->factory = new FixtureFactory($this->getPropelConnection());

        $admin = $this->factory->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    protected function tearDown(): void
    {
        $this->injector->clear();

        parent::tearDown();
    }

    public function testTheSearchGivesTheOnlineStatusOfEveryProductAndStillOffersAnOfflineOne(): void
    {
        $edited = $this->product('STATUS-EDITED', 1);
        $online = $this->product('STATUS-ONLINE', 1);
        $offline = $this->product('STATUS-OFFLINE', 0);

        $this->client->request(
            'GET',
            '/admin/product/'.$edited->getId().'/available-associations/'.ProductAssociationType::CODE_ACCESSORY.'.json?q=STATUS-O',
        );
        self::assertResponseIsSuccessful();

        $statusById = [];
        foreach (json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR) as $item) {
            $statusById[$item['id']] = $item['visible'];
        }

        self::assertSame(
            [(int) $offline->getId() => false, (int) $online->getId() => true],
            $statusById,
        );
    }

    public function testTheTableOfRelatedProductsShowsTheOnlineStatusOfEachOne(): void
    {
        $edited = $this->product('STATUS-EDITED', 1);
        $this->factory->accessory($edited, $this->product('STATUS-ONLINE', 1, 'Case <b>bold</b>'), 1);
        $this->factory->accessory($edited, $this->product('STATUS-OFFLINE', 0), 2);

        $crawler = $this->client->request('GET', '/admin/products/update?product_id='.$edited->getId().'&current_tab=related');
        self::assertResponseIsSuccessful();

        $statuses = $crawler->filter('[data-testid="relation-status"]')->each(
            static fn ($node): string => trim($node->text()),
        );
        self::assertSame(['Online', 'Offline'], $statuses);
        // The title shares its cell with the marker, and is still printed as text.
        self::assertStringContainsString('Case &lt;b&gt;bold&lt;/b&gt;', (string) $this->client->getResponse()->getContent());
    }

    private function product(string $ref, int $visible, ?string $title = null): Product
    {
        $category = $this->factory->category();
        $taxRule = $this->factory->taxRule();
        $currency = CurrencyQuery::create()->findOneByByDefault(1) ?? $this->factory->currency();

        $overrides = ['ref' => $ref, 'visible' => $visible];
        if (null !== $title) {
            $overrides['title'] = $title;
        }

        return $this->factory->product($category, $taxRule, $currency, $overrides);
    }
}
