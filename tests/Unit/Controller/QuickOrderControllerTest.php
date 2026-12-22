<?php

declare(strict_types=1);

namespace Setono\SyliusQuickOrderPlugin\Tests\Unit\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Setono\SyliusQuickOrderPlugin\Controller\QuickOrderController;
use Setono\SyliusQuickOrderPlugin\Form\Type\ProductVariantTextType;
use Sylius\Component\Core\Factory\CartItemFactoryInterface;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\Model\OrderItem;
use Sylius\Component\Core\Model\ProductVariant;
use Sylius\Component\Core\Repository\ProductVariantRepositoryInterface;
use Sylius\Component\Order\Context\CartContextInterface;
use Sylius\Component\Order\Modifier\OrderItemQuantityModifierInterface;
use Sylius\Component\Order\Modifier\OrderModifierInterface;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Posts the quick order form to the controller without the page's script, with the plugin's form types and without
 * validation, which the form tests cover
 */
final class QuickOrderControllerTest extends TestCase
{
    private const FORM = 'setono_sylius_quick_order__quick_order';

    private ProductVariant $variant;

    private Session $session;

    protected function setUp(): void
    {
        $this->variant = new ProductVariant();
        $this->variant->setCode('MUG_BLUE');
        $this->session = new Session(new MockArraySessionStorage());
    }

    /**
     * @test
     *
     * @dataProvider provideFormsWithoutAnySku
     *
     * @param array<string, mixed> $form
     */
    public function it_adds_nothing_and_says_so_when_no_line_has_a_sku(array $form): void
    {
        $cartContext = $this->createMock(CartContextInterface::class);
        $cartContext->expects(self::never())->method('getCart');

        $orderModifier = $this->createMock(OrderModifierInterface::class);
        $orderModifier->expects(self::never())->method('addToOrder');

        $managerRegistry = $this->createMock(ManagerRegistry::class);
        $managerRegistry->expects(self::never())->method('getManagerForClass');

        $response = $this->post(
            $form,
            $cartContext,
            $this->createStub(CartItemFactoryInterface::class),
            $this->createStub(OrderItemQuantityModifierInterface::class),
            $orderModifier,
            $managerRegistry,
        );

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/quick-order', $response->getTargetUrl());
        self::assertSame(['setono_sylius_quick_order.no_products_added_to_cart'], $this->session->getFlashBag()->get('error'));
        self::assertSame([], $this->session->getFlashBag()->get('success'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideFormsWithoutAnySku(): iterable
    {
        yield 'a line without a SKU' => [['items' => [['quantity' => '1', 'variant' => '']]]];
        // what the page's script posts when it has removed every line, as all of them were blank
        yield 'no lines' => [[]];
    }

    /**
     * @test
     */
    public function it_adds_the_lines_with_a_sku_and_ignores_the_others(): void
    {
        $cart = new Order();
        $cartContext = $this->createStub(CartContextInterface::class);
        $cartContext->method('getCart')->willReturn($cart);

        $cartItem = new OrderItem();
        $cartItemFactory = $this->createStub(CartItemFactoryInterface::class);
        $cartItemFactory->method('createNew')->willReturn($cartItem);

        $orderItemQuantityModifier = $this->createMock(OrderItemQuantityModifierInterface::class);
        $orderItemQuantityModifier->expects(self::once())->method('modify')->with($cartItem, 2);

        $orderModifier = $this->createMock(OrderModifierInterface::class);
        $orderModifier->expects(self::once())->method('addToOrder')->with($cart, $cartItem);

        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('persist')->with($cart);
        $manager->expects(self::once())->method('flush');
        $managerRegistry = $this->createStub(ManagerRegistry::class);
        $managerRegistry->method('getManagerForClass')->willReturn($manager);

        $response = $this->post(
            ['items' => [
                ['quantity' => '1', 'variant' => ''],
                ['quantity' => '2', 'variant' => 'MUG_BLUE'],
            ]],
            $cartContext,
            $cartItemFactory,
            $orderItemQuantityModifier,
            $orderModifier,
            $managerRegistry,
        );

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame($this->variant, $cartItem->getVariant());
        self::assertSame(['setono_sylius_quick_order.products_added_to_cart'], $this->session->getFlashBag()->get('success'));
        self::assertSame([], $this->session->getFlashBag()->get('error'));
    }

    /**
     * @param array<string, mixed> $form
     */
    private function post(
        array $form,
        CartContextInterface $cartContext,
        CartItemFactoryInterface $cartItemFactory,
        OrderItemQuantityModifierInterface $orderItemQuantityModifier,
        OrderModifierInterface $orderModifier,
        ManagerRegistry $managerRegistry,
    ): Response {
        $repository = $this->createStub(ProductVariantRepositoryInterface::class);
        $repository->method('findOneBy')->willReturnCallback(
            fn (array $criteria): ?ProductVariant => $criteria === ['code' => 'MUG_BLUE'] ? $this->variant : null,
        );

        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/quick-order');

        $request = Request::create('/quick-order', 'POST', [self::FORM => $form]);
        $request->setSession($this->session);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $container = new Container();
        $container->set('form.factory', Forms::createFormFactoryBuilder()
            ->addExtension(new HttpFoundationExtension())
            ->addType(new ProductVariantTextType($repository))
            ->getFormFactory());
        $container->set('router', $router);
        $container->set('request_stack', $requestStack);

        $controller = new QuickOrderController($cartContext, $cartItemFactory, $orderItemQuantityModifier, $orderModifier, $managerRegistry);
        $controller->setContainer($container);

        return $controller->index($request);
    }
}
