<?php

declare(strict_types=1);

namespace App\Domains\Institutional\Application\Queries\Profile;

use App\Domains\Institutional\Domain\ValueObjects\ProfileOwner;
use App\Domains\Media\Domain\Models\MediaAsset;

final readonly class FindProfileLogoQuery
{
    public function execute(ProfileOwner $owner, int $id): MediaAsset
    {
        return MediaAsset::where('account_id', $owner->accountId)
            ->where('company_id', $owner->companyId)
            ->where('establishment_id', $owner->establishmentId)
            ->where('purpose', 'logo')
            ->where('status', 'ready')
            ->findOrFail($id);
    }
}
