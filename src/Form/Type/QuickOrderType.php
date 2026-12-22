<?php

declare(strict_types=1);

namespace Setono\SyliusQuickOrderPlugin\Form\Type;

use Setono\SyliusQuickOrderPlugin\Controller\Command\QuickOrder;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\Util\StringUtil;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class QuickOrderType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('items', CollectionType::class, [
                'entry_type' => QuickOrderItemType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
            ])
            ->addEventListener(FormEvents::PRE_SUBMIT, self::removeLinesWithoutSku(...))
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => QuickOrder::class,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'setono_sylius_quick_order__quick_order';
    }

    /**
     * Ignores the lines whose SKU is blank, as the page's script does before it submits, so that a form posted without
     * the script adds the other lines. It decides from the submitted SKU because an unknown SKU maps to no variant too,
     * and that line must keep its error
     */
    private static function removeLinesWithoutSku(FormEvent $event): void
    {
        $data = $event->getData();
        if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
            return;
        }

        $data['items'] = array_filter(
            $data['items'],
            static fn (mixed $line): bool => !is_array($line) || !self::isBlank($line['variant'] ?? null),
        );

        $event->setData($data);
    }

    private static function isBlank(mixed $sku): bool
    {
        // the SKU field trims its value the same way
        return null === $sku || (is_string($sku) && '' === StringUtil::trim($sku));
    }
}
