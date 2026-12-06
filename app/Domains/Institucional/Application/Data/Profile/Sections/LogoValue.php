<?php

declare(strict_types=1);

namespace App\Domains\Institucional\Application\Data\Profile\Sections;

use App\Domains\Institucional\Domain\Contracts\SectionValue;
use Illuminate\Support\Facades\Validator;

final readonly class LogoValue implements SectionValue
{
    public function __construct(public ?int $mediaId) {}

    public static function fromInput(array $input, array $current): static
    {
        $data = Validator::validate(array_replace($current, $input), ['media_id' => ['present', 'nullable', 'integer', 'min:1']]);

        return new self(isset($data['media_id']) ? (int) $data['media_id'] : null);
    }

    public static function empty(): static
    {
        return new self(null);
    }

    public static function default(): static
    {
        return self::empty();
    }

    public function toArray(): array
    {
        return ['media_id' => $this->mediaId];
    }
}
