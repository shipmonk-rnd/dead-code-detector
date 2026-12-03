<?php declare(strict_types = 1);

namespace SymfonyMapPayload;

use Attribute;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use function array_diff;
use function array_values;
use function class_exists;
use function print_r;

// CustomMapPayload below extends a class that exists only in symfony/http-kernel >= 6.3; prevent a fatal in testNoFatalError
if (!class_exists(MapRequestPayload::class)) {
    return;
}

class CreateUserDto {
    public function __construct(
        public readonly string $name,
        public readonly string $email,
    ) {}
}

class MapPayloadController {
    #[Route('/api/users', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] CreateUserDto $dto,
    ): void {
        echo $dto->name;
        echo $dto->email;
    }
}

class QueryStringDto {
    public function __construct(
        public readonly int $page,
        public readonly int $limit, // error: Property SymfonyMapPayload\QueryStringDto::$limit is never read
    ) {}
}

class QueryStringController {
    #[Route('/api/items')]
    public function list(
        #[MapQueryString] QueryStringDto $query,
    ): void {
        echo $query->page;
    }
}

#[Attribute(Attribute::TARGET_PARAMETER)]
class CustomMapPayload extends MapRequestPayload {}

class CustomAttributeDto {
    public function __construct(
        public readonly string $title,
    ) {}
}

class CustomAttributeController {
    #[Route('/api/custom', methods: ['POST'])]
    public function create(
        #[CustomMapPayload] CustomAttributeDto $dto,
    ): void {
        echo $dto->title;
    }
}

class NullableQueryDto {
    public function __construct(
        public readonly string $sort,
    ) {}
}

class NullableQueryController {
    #[Route('/api/nullable')]
    public function list(
        #[MapQueryString] ?NullableQueryDto $query = null,
    ): void {
        echo $query?->sort;
    }
}

class SetterBasedDto {
    private string $name; // error: Property SymfonyMapPayload\SetterBasedDto::$name is never read

    /** @var array<string, string> */
    private array $extras = []; // error: Property SymfonyMapPayload\SetterBasedDto::$extras is never read

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function setNickname(string $nickname): void // setter without backing property, still called by PropertyAccessor
    {
        $this->extras['nickname'] = $nickname;
    }

    protected function setInternal(string $value): void // error: Unused SymfonyMapPayload\SetterBasedDto::setInternal
    {
        $this->extras['internal'] = $value;
    }

    public function setDefaults(): void // error: Unused SymfonyMapPayload\SetterBasedDto::setDefaults
    {
        $this->extras = [];
    }
}

class SetterController {
    #[Route('/api/setter')]
    public function create(
        #[MapRequestPayload] SetterBasedDto $dto,
    ): void {}
}

class UnwritablePropsDto {
    public string $writable;

    private string $untouched; // error: Property SymfonyMapPayload\UnwritablePropsDto::$untouched is never read // error: Property SymfonyMapPayload\UnwritablePropsDto::$untouched is never written
}

class UnwritablePropsController {
    #[Route('/api/unwritable', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] UnwritablePropsDto $dto,
    ): void {
        echo $dto->writable;
    }
}

class NestedAddressDto {
    public function __construct(
        public readonly string $city,
        public readonly string $zip, // error: Property SymfonyMapPayload\NestedAddressDto::$zip is never read
    ) {}
}

class NestedMetadataDto {
    private ?string $source = null; // error: Property SymfonyMapPayload\NestedMetadataDto::$source is never read

    public function setSource(string $source): void
    {
        $this->source = $source;
    }
}

class OrderDto {
    private ?NestedMetadataDto $metadata = null; // error: Property SymfonyMapPayload\OrderDto::$metadata is never read

    public function __construct(
        public readonly string $number,
        public readonly NestedAddressDto $shippingAddress,
    ) {}

    public function setMetadata(NestedMetadataDto $metadata): void
    {
        $this->metadata = $metadata;
    }
}

class OrderController {
    #[Route('/api/orders', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] OrderDto $dto,
    ): void {
        echo $dto->number;
        echo $dto->shippingAddress->city;
    }
}

class CartLineDto {
    public function __construct(
        public readonly string $product,
        public readonly int $quantity, // error: Property SymfonyMapPayload\CartLineDto::$quantity is never read
    ) {}
}

class CartCouponDto {
    public ?string $code = null;
}

class CartDto {
    /** @var list<CartCouponDto> */
    public array $coupons = [];

    /**
     * @param list<CartLineDto> $lines
     */
    public function __construct(
        public readonly array $lines,
    ) {}
}

class CartController {
    #[Route('/api/cart', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] CartDto $dto,
    ): void {
        foreach ($dto->lines as $line) {
            echo $line->product;
        }

        foreach ($dto->coupons as $coupon) {
            echo $coupon->code;
        }
    }
}

abstract class AbstractPayloadDto {
    public ?string $requestId = null;

    private ?string $locale = null; // error: Property SymfonyMapPayload\AbstractPayloadDto::$locale is never read

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }
}

class ChildPayloadDto extends AbstractPayloadDto {
    public ?string $comment = null;
}

class ChildPayloadController {
    #[Route('/api/child', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] ChildPayloadDto $dto,
    ): void {
        echo $dto->requestId;
        echo $dto->comment;
    }
}

class CollectionDto {
    /** @var list<string> */
    private array $tags = [];

    public function addTag(string $tag): void
    {
        $this->tags[] = $tag;
    }

    public function removeTag(string $tag): void
    {
        $this->tags = array_values(array_diff($this->tags, [$tag]));
    }

    public function addOrphan(string $value): void // error: Unused SymfonyMapPayload\CollectionDto::addOrphan
    {
        $this->tags[] = $value;
    }

    /** @return list<string> */
    public function getTags(): array
    {
        return $this->tags;
    }
}

class CollectionController {
    #[Route('/api/collection', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] CollectionDto $dto,
    ): void {
        print_r($dto->getTags());
    }
}

class InvoiceLineDto {
    public function setSku(string $sku): void {} // typed only by InvoiceDto::getLines() @return
}

class InvoiceSummaryDto {
    public function setText(string $text): void {} // error: Unused SymfonyMapPayload\InvoiceSummaryDto::setText
}

class InvoiceDto {
    private array $lines = [];

    public function setLines(array $lines): void
    {
        $this->lines = $lines;
    }

    /** @return list<InvoiceLineDto> */
    public function getLines(): array
    {
        return $this->lines;
    }

    public function getSummary(): InvoiceSummaryDto // read-only attribute, never denormalized
    {
        return new InvoiceSummaryDto();
    }
}

class InvoiceController {
    #[Route('/api/invoices', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] InvoiceDto $dto,
    ): void {
        print_r($dto->getLines());
        print_r($dto->getSummary());
    }
}

class LabelDto {
    public function setText(string $text): void {} // typed only by LabelledDto::$labels @var
}

class LabelledDto {
    /** @var list<LabelDto> */
    private array $labels = [];

    public function setLabels(array $labels): void
    {
        $this->labels = $labels;
    }

    public function hasLabels(): bool
    {
        return $this->labels !== [];
    }
}

class LabelledController {
    #[Route('/api/labelled', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] LabelledDto $dto,
    ): void {
        echo $dto->hasLabels();
    }
}

class SegmentDto {
    public function setName(string $name): void {} // typed only by RouteDto::$segments @var; Symfony reads it only when framework.property_info.with_constructor_extractor is off, marked as used in both modes
}

class RouteDto {
    /** @var list<SegmentDto> */
    public readonly array $segments;

    public function __construct(array $segments)
    {
        $this->segments = $segments;
    }
}

class RouteController {
    #[Route('/api/routes', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] RouteDto $dto,
    ): void {
        print_r($dto->segments);
    }
}

class LayoutDto {
    public function setColumns(int $columns): void {} // error: Unused SymfonyMapPayload\LayoutDto::setColumns
}

class PaletteDto {
    public function setPrimary(string $primary): void {} // error: Unused SymfonyMapPayload\PaletteDto::setPrimary
}

class ThemeDto {
    public function setLayout(string $layout): void {}

    public function getLayout(string $breakpoint): LayoutDto // PropertyInfo ignores accessors with required parameters
    {
        return new LayoutDto();
    }

    public function setPalette(string $palette): void {}

    public static function getPalette(): PaletteDto // PropertyInfo ignores static accessors
    {
        return new PaletteDto();
    }
}

class ThemeController {
    #[Route('/api/themes', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] ThemeDto $dto,
    ): void {
        print_r($dto->getLayout('wide'));
        print_r(ThemeDto::getPalette());
    }
}
