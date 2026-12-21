<?php

declare(strict_types=1);

namespace Setono\SyliusQuickOrderPlugin\Validator\Constraints;

use Setono\SyliusQuickOrderPlugin\Controller\Command\QuickOrderItem;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Applies the rules of Sylius' AddingEligibleProductVariantToCartValidator, which guards the API's add to cart, in its
 * order, apart from its stock check. The variant field refuses an unknown variant code itself, and this constraint
 * leaves a line without a variant alone
 */
final class QuickOrderItemEligibilityValidator extends ConstraintValidator
{
    public function __construct(private readonly ChannelContextInterface $channelContext)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof QuickOrderItemEligibility) {
            throw new UnexpectedTypeException($constraint, QuickOrderItemEligibility::class);
        }

        if (!$value instanceof QuickOrderItem) {
            throw new UnexpectedValueException($value, QuickOrderItem::class);
        }

        $variant = $value->getVariant();
        if (null === $variant) {
            return;
        }

        $product = $variant->getProduct();
        if ($product instanceof ProductInterface &&
            $product->isEnabled() &&
            $variant->isEnabled() &&
            $product->hasChannel($this->channelContext->getChannel())
        ) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->atPath('variant')
            ->addViolation();
    }
}
