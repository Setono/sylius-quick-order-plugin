<?php

declare(strict_types=1);

namespace Setono\SyliusQuickOrderPlugin\Tests\Unit\Template;

use Setono\SyliusQuickOrderPlugin\Controller\Command\QuickOrder;
use Setono\SyliusQuickOrderPlugin\Controller\Command\QuickOrderItem;
use Setono\SyliusQuickOrderPlugin\Form\Type\ProductVariantTextType;
use Setono\SyliusQuickOrderPlugin\Form\Type\QuickOrderType;
use Sylius\Component\Core\Model\ProductVariant;
use Sylius\Component\Core\Repository\ProductVariantRepositoryInterface;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\YamlFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * Renders the quick order page's form template with the plugin's form types and form theme. The page itself extends
 * the shop's layout, which needs a channel and a database, and the test application cannot load its routes with the
 * lowest dependencies, so the Twig environment is built here
 */
final class QuickOrderFormTest extends TypeTestCase
{
    private const SKU = 'MUG_BLUE';

    protected function getExtensions(): array
    {
        $csrfTokenManager = $this->createStub(CsrfTokenManagerInterface::class);
        $csrfTokenManager->method('getToken')->willReturn(new CsrfToken('setono_sylius_quick_order__quick_order', 'fresh'));
        // the token the form was rendered with is no longer in the session, as when the session has ended
        $csrfTokenManager->method('isTokenValid')->willReturn(false);

        return [new CsrfExtension($csrfTokenManager)];
    }

    protected function getTypes(): array
    {
        $variant = new ProductVariant();
        $variant->setCode(self::SKU);

        $repository = $this->createStub(ProductVariantRepositoryInterface::class);
        $repository->method('findOneBy')->willReturnCallback(
            static fn (array $criteria): ?ProductVariant => $criteria === ['code' => self::SKU] ? $variant : null,
        );
        $repository->method('getClassName')->willReturn(ProductVariant::class);

        return [new ProductVariantTextType($repository)];
    }

    /**
     * @test
     */
    public function it_renders_the_errors_of_the_form_itself_above_the_lines(): void
    {
        $quickOrder = new QuickOrder();
        $quickOrder->addItem(new QuickOrderItem());

        $form = $this->factory->create(QuickOrderType::class, $quickOrder);
        $form->submit(['items' => [['quantity' => '3', 'variant' => self::SKU]], '_token' => 'expired']);

        // Symfony's CSRF validation puts its error on the form itself, not on a line
        self::assertFalse($form->isValid());

        $html = $this->twig()->render('@SetonoSyliusQuickOrderPlugin/shop/quick_order/_quick_order_form.html.twig', [
            'form' => $form->createView(),
        ]);

        $error = strpos($html, 'The CSRF token is invalid. Please try to resubmit the form.');
        self::assertIsInt($error, 'The form renders its own error');

        $lines = strpos($html, '<table');
        self::assertIsInt($lines);
        self::assertLessThan($lines, $error, 'The error comes above the lines');

        // the line comes back as it was submitted, with a fresh token, so submitting the form again adds it
        self::assertMatchesRegularExpression('/<input type="number"[^>]* name="setono_sylius_quick_order__quick_order\[items\]\[0\]\[quantity\]"[^>]* value="3"/', $html);
        self::assertMatchesRegularExpression('/<input type="text"[^>]* name="setono_sylius_quick_order__quick_order\[items\]\[0\]\[variant\]"[^>]* value="' . self::SKU . '"/', $html);
        self::assertMatchesRegularExpression('/<input type="hidden"[^>]* name="setono_sylius_quick_order__quick_order\[_token\]" value="fresh"/', $html);
    }

    /**
     * @test
     *
     * @dataProvider provideRefusedSubmitsWithoutLines
     *
     * @param array<string, mixed> $submitted
     */
    public function it_renders_a_refused_form_without_lines(array $submitted): void
    {
        $quickOrder = new QuickOrder();
        $quickOrder->addItem(new QuickOrderItem());

        $form = $this->factory->create(QuickOrderType::class, $quickOrder);
        $form->submit($submitted);

        self::assertFalse($form->isValid());
        self::assertCount(0, $form->get('items'));

        $html = $this->twig()->render('@SetonoSyliusQuickOrderPlugin/shop/quick_order/_quick_order_form.html.twig', [
            'form' => $form->createView(),
        ]);

        self::assertStringContainsString('The CSRF token is invalid. Please try to resubmit the form.', $html);
        self::assertMatchesRegularExpression('#<tbody>\s*</tbody>#', $html);
        // the page's script adds lines from the prototype
        self::assertMatchesRegularExpression('/<table[^>]* data-index="0" data-prototype="[^"]*__name__/', $html);
        // form_end must not render the collection again: with it comes its prototype, which Sylius' form theme
        // renders a second time and Twig refuses ("Field "__name__" has already been rendered")
        self::assertStringNotContainsString('id="setono_sylius_quick_order__quick_order_items"', $html);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideRefusedSubmitsWithoutLines(): iterable
    {
        // what the page's script posts when every line was blank and the form token has expired
        yield 'no lines' => [['_token' => 'expired']];
        yield 'only lines without a SKU' => [['items' => [['quantity' => '1', 'variant' => '']], '_token' => 'expired']];
    }

    /**
     * The plugin's templates and form theme after Symfony's default one, and the plugin's routes
     */
    private function twig(): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(dirname(__DIR__, 3) . '/src/Resources/views', 'SetonoSyliusQuickOrderPlugin');
        $loader->addPath(dirname((string) (new \ReflectionClass(FormExtension::class))->getFileName(), 2) . '/Resources/views/Form');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new FormExtension());
        $twig->addExtension(new TranslationExtension());

        $routes = (new YamlFileLoader(new FileLocator(dirname(__DIR__, 3) . '/src/Resources/config/routes')))->load('shop.yaml');
        $twig->addExtension(new RoutingExtension(new UrlGenerator($routes, new RequestContext())));

        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            FormRenderer::class => static fn (): FormRenderer => new FormRenderer(new TwigRendererEngine([
                'form_div_layout.html.twig',
                '@SetonoSyliusQuickOrderPlugin/shop/quick_order/form/theme.html.twig',
            ], $twig)),
        ]));

        return $twig;
    }
}
