<?php

declare(strict_types=1);

namespace Setono\SyliusQuickOrderPlugin\Tests\Functional\Validator\Constraints;

use Setono\SyliusQuickOrderPlugin\Controller\Command\QuickOrder;
use Setono\SyliusQuickOrderPlugin\Controller\Command\QuickOrderItem;
use Sylius\Component\Core\Model\Product;
use Sylius\Component\Core\Model\ProductVariant;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Validates with the test application's validator, so the plugin's validation mapping, service and translations are
 * what an application gets. The line's variant is disabled: the validator then refuses it without asking for the
 * current channel, which needs a request and a database
 */
final class QuickOrderItemEligibilityTest extends KernelTestCase
{
    /**
     * @test
     */
    public function it_refuses_a_quick_order_line_whose_product_cannot_be_ordered_on_its_variant(): void
    {
        $variant = new ProductVariant();
        $variant->setEnabled(false);
        (new Product())->addVariant($variant);

        $item = new QuickOrderItem();
        $item->setVariant($variant);

        $quickOrder = new QuickOrder();
        $quickOrder->addItem($item);

        $validator = self::getContainer()->get('validator');
        self::assertInstanceOf(ValidatorInterface::class, $validator);

        $violations = $validator->validate($quickOrder);

        self::assertCount(1, $violations);
        self::assertSame('items[0].variant', $violations->get(0)->getPropertyPath());
        self::assertSame("This product can't be ordered.", $violations->get(0)->getMessage());
    }

    /**
     * @test
     *
     * @dataProvider provideMessages
     */
    public function it_translates_the_message(string $locale, string $message): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        self::assertSame(
            $message,
            $translator->trans('setono_sylius_quick_order.quick_order_item.not_eligible', [], 'validators', $locale),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMessages(): iterable
    {
        yield 'English' => ['en', "This product can't be ordered."];
        yield 'Norwegian' => ['no', 'Dette produktet kan ikke bestilles.'];
        yield 'Norwegian Bokmål' => ['nb', 'Dette produktet kan ikke bestilles.'];
    }
}
