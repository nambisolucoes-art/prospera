<?php

declare(strict_types=1);

namespace App\Domains\Media\Infrastructure\Storage;

use App\Domains\Media\Domain\Contracts\MediaPipelineProbe;

final class NullMediaPipelineProbe implements MediaPipelineProbe
{
    public function reach(string $point): void {}
}
