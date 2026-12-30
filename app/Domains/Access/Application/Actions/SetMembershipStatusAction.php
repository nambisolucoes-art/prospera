<?php

declare(strict_types=1);

namespace App\Domains\Access\Application\Actions;

use App\Domains\Access\Application\Context\AccountContext;
use App\Domains\Access\Application\Context\EffectivePermissions;
use App\Domains\Access\Domain\Models\AccountMembership;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Platform\Domain\Models\Client;
use App\Domains\Tags\Domain\Models\Tag;
use App\Support\Exceptions\OperationNotAllowed;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class SetMembershipStatusAction
{
    public function __construct(private AccountContext $accounts, private EffectivePermissions $permissions) {}

    public function execute(int $accountId, int $membershipId, bool $active): void
    {
        if ($this->accounts->requireId() !== $accountId) {
            throw new OperationNotAllowed;
        }

        AuditLog::transaction(function () use ($accountId, $membershipId, $active): void {
            Client::whereKey($accountId)->lockForUpdate()->firstOrFail();
            $this->permissions->forget();

            $node = AccessNode::tenant($accountId);

            if ($active) {
                Gate::authorize('account.users.reactivate', $node);
            } else {
                Gate::authorize('account.users.revoke', $node);
            }

            $membership = AccountMembership::where('account_id', $accountId)->lockForUpdate()->findOrFail($membershipId);

            if (! $active && $membership->isLastActiveAdministrator()) {
                throw ValidationException::withMessages([
                    'tag_ids' => 'Mantenha ao menos um administrador da conta com acesso.',
                ]);
            }

            $membership->status = $active ? 'active' : 'suspended';
            $membership->saveOrFail();

            $person = $membership->person()->lockForUpdate()->firstOrFail();
            $tag = Tag::userTag($accountId);
            $before = $person->tags()->orderBy('tags.id')->pluck('tags.id')->all();

            if ($active) {
                $person->tags()->syncWithoutDetaching([$tag->id]);
            } else {
                $person->tags()->detach($tag->id);
            }

            $after = $person->tags()->orderBy('tags.id')->pluck('tags.id')->all();
            $person->recordAuditFieldChange('tag_ids', $before, $after, 'Etiquetas');
        });

        $this->accounts->forget();
        $this->permissions->forget();
    }
}
