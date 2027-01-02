<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Domain\Models\FinancialEntryAttachment;
use App\Domains\Organization\Domain\Models\DocumentSettings;
use App\Domains\Platform\Domain\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsCommercialScenario;
use Tests\TestCase;

final class StorageUsageTest extends TestCase
{
    use BuildsCommercialScenario;
    use RefreshDatabase;

    public function test_usage_sums_only_the_files_of_the_account(): void
    {
        Storage::fake(DocumentSettings::DISK);
        Storage::fake(FinancialEntryAttachment::DISK);
        $account = $this->account();
        $other = $this->account('Outro grupo');
        $user = $this->administrator($account);
        $this->media($account, $user, 1000);
        $this->media($account, $user, 500);
        $this->media($other, $user, 9000);
        Storage::disk(DocumentSettings::DISK)->put('logo.png', '12345');
        DocumentSettings::query()->forceCreate(['account_id' => $account->id, 'logo_path' => 'logo.png', 'logo_name' => 'logo.png']);

        Storage::disk(FinancialEntryAttachment::DISK)->put($account->id.'/perdido', '1234567');
        Storage::disk(FinancialEntryAttachment::DISK)->put($other->id.'/perdido', '123');

        $url = '/contas/'.$account->code.'/sistema/consumo';
        $page = $this->actingAs($user)->getJson($url)->assertOk();

        $this->assertSame(
            [['logo', 2, 1500], ['unregistered', 1, 7], ['report_logo', 1, 5]],
            array_map(static fn (array $row): array => [$row['nature'], $row['files'], $row['bytes']], $page->json('usage')),
        );
        $this->assertSame([1000, 500, 5], array_column($page->json('rows.data'), 'bytes'));
        $this->assertSame([5], array_column($this->getJson($url.'?nature=report_logo')->json('rows.data'), 'bytes'));
        $this->assertSame([1000], array_column($this->getJson($url.'?search=arquivo 1000')->json('rows.data'), 'bytes'));
    }

    public function test_usage_requires_its_own_permission(): void
    {
        $account = $this->account();
        $role = $this->role($account, 'Auditor', ['account.audit.list']);
        $this->actingAs($this->operator($account, [[$role, AccessNode::tenant($account->id)]]));

        $this->getJson('/contas/'.$account->code.'/sistema/consumo')->assertForbidden();
    }

    private function media(Client $account, User $user, int $bytes): void
    {
        $company = $this->company($account, 'Empresa '.$bytes, str_pad((string) $bytes, 8, '1'));
        DB::table('media_assets')->insert([
            'account_id' => $account->id, 'company_id' => $company->id, 'purpose' => 'logo', 'alt_text' => 'Arquivo '.$bytes, 'original_path' => 'arquivo-'.$bytes,
            'mime' => 'image/png', 'bytes' => $bytes, 'width' => 10, 'height' => 10, 'sha256' => str_repeat('a', 64),
            'uploaded_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
