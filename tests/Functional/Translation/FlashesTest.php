<?php

declare(strict_types=1);

namespace Setono\SyliusQuickOrderPlugin\Tests\Functional\Translation;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class FlashesTest extends KernelTestCase
{
    /**
     * @test
     *
     * @dataProvider provideMessages
     */
    public function it_translates_the_message_that_no_products_were_added(string $locale, string $message): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        self::assertSame(
            $message,
            $translator->trans('setono_sylius_quick_order.no_products_added_to_cart', [], 'flashes', $locale),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMessages(): iterable
    {
        yield 'English' => ['en', 'No products were added to your cart. Enter a SKU on at least one line.'];
        yield 'Norwegian' => ['no', 'Ingen produkter ble lagt i handlekurven. Skriv inn et varenummer på minst én linje.'];
        yield 'Norwegian Bokmål' => ['nb', 'Ingen produkter ble lagt i handlekurven. Skriv inn et varenummer på minst én linje.'];
    }
}
