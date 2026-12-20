<?php

declare(strict_types=1);

namespace Setono\SyliusQuickOrderPlugin\Tests\Unit\Validator\Constraints;

use Setono\SyliusQuickOrderPlugin\Controller\Command\QuickOrderItem;
use Setono\SyliusQuickOrderPlugin\Validator\Constraints\QuickOrderItemEligibility;
use Setono\SyliusQuickOrderPlugin\Validator\Constraints\QuickOrderItemEligibilityValidator;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\Product;
use Sylius\Component\Core\Model\ProductVariant;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

final class QuickOrderItemEligibilityValidatorTest extends ConstraintValidatorTestCase
{
    private ChannelInterface $channel;

    protected function setUp(): void
    {
        $this->channel = new Channel();
        $this->channel->setCode('WEB');

        parent::setUp();
    }

    protected function createValidator(): QuickOrderItemEligibilityValidator
    {
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willReturn($this->channel);

        return new QuickOrderItemEligibilityValidator($channelContext);
    }

    /**
     * @test
     */
    public function it_accepts_an_enabled_variant_of_an_enabled_product_in_the_current_channel(): void
    {
        $this->validator->validate($this->item(), new QuickOrderItemEligibility());

        $this->assertNoViolation();
    }

    /**
     * @test
     */
    public function it_refuses_a_disabled_variant(): void
    {
        $this->validator->validate($this->item(variantEnabled: false), new QuickOrderItemEligibility());

        $this->buildViolation('setono_sylius_quick_order.quick_order_item.not_eligible')
            ->atPath('property.path.variant')
            ->assertRaised();
    }

    /**
     * @test
     */
    public function it_refuses_an_enabled_variant_of_a_disabled_product(): void
    {
        $this->validator->validate($this->item(productEnabled: false), new QuickOrderItemEligibility());

        $this->buildViolation('setono_sylius_quick_order.quick_order_item.not_eligible')
            ->atPath('property.path.variant')
            ->assertRaised();
    }

    /**
     * @test
     */
    public function it_refuses_a_product_that_is_only_in_another_channel(): void
    {
        $this->validator->validate($this->item(productInChannel: false), new QuickOrderItemEligibility());

        $this->buildViolation('setono_sylius_quick_order.quick_order_item.not_eligible')
            ->atPath('property.path.variant')
            ->assertRaised();
    }

    /**
     * @test
     */
    public function it_accepts_a_line_without_a_variant(): void
    {
        $this->validator->validate(new QuickOrderItem(), new QuickOrderItemEligibility());

        $this->assertNoViolation();
    }

    /**
     * @test
     */
    public function it_refuses_a_variant_without_a_product(): void
    {
        $item = new QuickOrderItem();
        $item->setVariant(new ProductVariant());

        $this->validator->validate($item, new QuickOrderItemEligibility());

        $this->buildViolation('setono_sylius_quick_order.quick_order_item.not_eligible')
            ->atPath('property.path.variant')
            ->assertRaised();
    }

    /**
     * @test
     */
    public function it_refuses_a_constraint_it_does_not_validate(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate($this->item(), new NotNull());
    }

    /**
     * @test
     */
    public function it_refuses_a_value_that_is_not_a_quick_order_item(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate(new ProductVariant(), new QuickOrderItemEligibility());
    }

    private function item(
        bool $variantEnabled = true,
        bool $productEnabled = true,
        bool $productInChannel = true,
    ): QuickOrderItem {
        $product = new Product();
        $product->setEnabled($productEnabled);
        $otherChannel = new Channel();
        $otherChannel->setCode('OTHER');
        $product->addChannel($productInChannel ? $this->channel : $otherChannel);

        $variant = new ProductVariant();
        $variant->setEnabled($variantEnabled);
        $product->addVariant($variant);

        $item = new QuickOrderItem();
        $item->setVariant($variant);

        return $item;
    }
}
