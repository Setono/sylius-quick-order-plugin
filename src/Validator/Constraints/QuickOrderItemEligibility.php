<?php

declare(strict_types=1);

namespace Setono\SyliusQuickOrderPlugin\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

final class QuickOrderItemEligibility extends Constraint
{
    public string $message = 'setono_sylius_quick_order.quick_order_item.not_eligible';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
