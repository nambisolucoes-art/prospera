<?php

declare(strict_types=1);

namespace App\Domains\Institucional\Application\Queries\Profile;

use App\Domains\Institucional\Domain\Models\ProfileSection;
use App\Domains\Midia\Domain\Contracts\MediaUsageChecker;
use App\Domains\Midia\Domain\Models\MediaAsset;

final readonly class ProfileLogoUsage implements MediaUsageChecker
{
    public function isUsed(MediaAsset $media): bool
    {
        return $media->purpose === 'logo' && ProfileSection::where('account_id', $media->account_id)
            ->where('company_id', $media->company_id)
            ->where('establishment_id', $media->establishment_id)
            ->where('section', 'logo')
            ->where(fn ($query) => $query->where('value->media_id', $media->id)
                ->orWhere('published_value->media_id', $media->id))
            ->exists();
    }
}
