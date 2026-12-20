<?php

declare(strict_types=1);

namespace Setono\SyliusQuickOrderPlugin\Tests\Unit\Form\Type;

use Setono\SyliusQuickOrderPlugin\Controller\Command\QuickOrder;
use Setono\SyliusQuickOrderPlugin\Form\Type\ProductVariantTextType;
use Setono\SyliusQuickOrderPlugin\Form\Type\QuickOrderType;
use Setono\SyliusQuickOrderPlugin\Validator\Constraints\QuickOrderItemEligibilityValidator;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Core\Model\Product;
use Sylius\Component\Core\Model\ProductVariant;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Core\Repository\ProductVariantRepositoryInterface;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Validator\ContainerConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;

/**
 * Validates with the plugin's own validation mapping, as an application's validator does
 */
final class QuickOrderTypeTest extends TypeTestCase
{
    /** @var array<string, ProductVariantInterface> */
    private array $variants = [];

    private ChannelContextInterface $channelContext;

    protected function setUp(): void
    {
        $channel = new Channel();
        $channel->setCode('WEB');

        $this->variants = [
            'ENABLED' => $this->variant($channel, true),
            'DISABLED' => $this->variant($channel, false),
        ];

        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willReturn($channel);
        $this->channelContext = $channelContext;

        parent::setUp();
    }

    /**
     * @test
     */
    public function it_refuses_a_line_whose_product_cannot_be_ordered_on_its_product_number_field(): void
    {
        $form = $this->submit(['ENABLED', 'DISABLED']);

        self::assertFalse($form->isValid());
        self::assertCount(0, $this->variantErrors($form, 0));
        self::assertSame(
            ['setono_sylius_quick_order.quick_order_item.not_eligible'],
            $this->variantErrors($form, 1),
        );
    }

    /**
     * @test
     */
    public function it_accepts_lines_whose_products_can_be_ordered(): void
    {
        $form = $this->submit(['ENABLED']);

        self::assertTrue($form->isValid());
    }

    protected function getExtensions(): array
    {
        $repository = $this->createStub(ProductVariantRepositoryInterface::class);
        $repository->method('findOneBy')->willReturnCallback(
            fn (array $criteria): ?ProductVariantInterface => $this->variants[(string) $criteria['code']] ?? null,
        );

        $constraintValidators = new Container();
        $constraintValidators->set(
            QuickOrderItemEligibilityValidator::class,
            new QuickOrderItemEligibilityValidator($this->channelContext),
        );

        $validator = Validation::createValidatorBuilder()
            ->addXmlMappings(glob(__DIR__ . '/../../../../src/Resources/config/validation/*.xml'))
            ->setConstraintValidatorFactory(new ContainerConstraintValidatorFactory($constraintValidators))
            ->getValidator()
        ;

        return [
            new PreloadedExtension([new ProductVariantTextType($repository)], []),
            new ValidatorExtension($validator),
        ];
    }

    /**
     * @param list<string> $productNumbers
     */
    private function submit(array $productNumbers): FormInterface
    {
        $form = $this->factory->create(QuickOrderType::class, new QuickOrder());
        $form->submit(['items' => array_map(
            static fn (string $productNumber): array => ['quantity' => '1', 'variant' => $productNumber],
            $productNumbers,
        )]);

        return $form;
    }

    /**
     * @return list<string>
     */
    private function variantErrors(FormInterface $form, int $line): array
    {
        $messages = [];
        foreach ($form->get('items')->get((string) $line)->get('variant')->getErrors() as $error) {
            $messages[] = $error->getMessageTemplate();
        }

        return $messages;
    }

    private function variant(Channel $channel, bool $enabled): ProductVariantInterface
    {
        $product = new Product();
        $product->addChannel($channel);

        $variant = new ProductVariant();
        $variant->setEnabled($enabled);
        $product->addVariant($variant);

        return $variant;
    }
}
