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
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Model\CurrencyQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The tab where the price, the tax, the stock and the promotion of a product are entered says
 * so, in every language, and keeps the anchor older links point to.
 */
final class ProductPricesAndStockTabTest extends WebIntegrationTestCase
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

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function languages(): iterable
    {
        yield 'French' => ['fr_FR', 'Prix et stock'];
        yield 'English' => ['en_US', 'Prices & stock'];
    }

    #[DataProvider('languages')]
    public function testTheTabOfThePricesAndTheStockIsNamedSoAndOpensFromItsOldAnchor(string $locale, string $name): void
    {
        $currency = CurrencyQuery::create()->findOneByByDefault(1) ?? $this->factory->currency();
        $product = $this->factory->product($this->factory->category(), $this->factory->taxRule(), $currency);

        $crawler = $this->client->request('GET', '/admin/products/update?product_id='.$product->getId().'&current_tab=pse&lang='.$locale);
        self::assertResponseIsSuccessful();

        $tab = $crawler->filter('[data-testid="product-tab-pse"]');
        self::assertSame($name, trim($tab->text()));
        self::assertStringContainsString('active', (string) $tab->attr('class'));
    }
}
