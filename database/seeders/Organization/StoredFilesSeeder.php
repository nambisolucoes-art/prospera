<?php

declare(strict_types=1);

namespace Database\Seeders\Organization;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Attachments\RemoveAttachmentAction;
use App\Domains\Finance\Application\Actions\Attachments\StoreAttachmentAction;
use App\Domains\Finance\Application\Data\Attachments\UploadAttachmentData;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntryAttachment;
use App\Domains\Media\Application\Actions\UploadMediaAction;
use App\Domains\Media\Application\Data\UploadMediaData;
use App\Domains\Media\Domain\ValueObjects\MediaOwner;
use App\Domains\Organization\Application\Actions\Documents\ChangeReportLogoAction;
use App\Domains\Organization\Application\Data\Documents\ReportLogoData;
use Carbon\Carbon;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Imagens da biblioteca, anexos dos lançamentos e logo dos PDFs, para a tela Consumo ter o que mostrar. */
final class StoredFilesSeeder extends Seeder
{
    use SeedsAccountScenario;

    private const MEDIA = [
        ['logo', 'Logotipo do Grupo Horizonte', 640, 480], ['banner', 'Fachada do Supermercado Centro', 1920, 820],
        ['banner', 'Ofertas de fim de ano', 1920, 820], ['gallery', 'Setor de hortifrúti', 1600, 1000],
        ['gallery', 'Padaria', 1600, 1000], ['og_image', 'Cartão do site', 1200, 630],
    ];

    public function run(): void
    {
        $accountId = $this->account()->id;
        if (DB::table('media_assets')->where('account_id', $accountId)->exists()) {
            return;
        }

        $moment = Carbon::getTestNow();
        Carbon::setTestNow();
        mt_srand(2027);
        $this->actAsAccountAdministrator();

        try {
            $this->media($accountId);
            $this->attachments(AccessNode::tenant($accountId), EntryDirection::Payable, 'Nota fiscal', 14);
            $this->attachments(AccessNode::tenant($accountId), EntryDirection::Receivable, 'Pedido', 8);
            app(ChangeReportLogoAction::class)
                ->execute(AccessNode::tenant($accountId), ReportLogoData::fromFile($this->image('Logo Horizonte', 480, 320)));
        } finally {
            $this->stopActing();
            Carbon::setTestNow($moment);
        }
    }

    private function media(int $accountId): void
    {
        $companies = DB::table('companies')->where('account_id', $accountId)->orderBy('id')->limit(2)->pluck('id')->all();
        foreach (self::MEDIA as $index => [$purpose, $text, $width, $height]) {
            app(UploadMediaAction::class)->execute(
                UploadMediaData::fromInput(['purpose' => $purpose, 'alt_text' => $text], $this->image($text, $width, $height)),
                MediaOwner::company($accountId, (int) $companies[$index % count($companies)]),
            );
        }
    }

    private function attachments(AccessNode $node, EntryDirection $direction, string $kind, int $count): void
    {
        $entries = DB::table('financial_entries')->where('account_id', $node->accountId)->where('direction', $direction->value)
            ->whereNull('canceled_at')->orderByDesc('id')->limit($count)->get(['id', 'number']);
        foreach ($entries as $entry) {
            $file = $this->pdf("{$kind} {$entry->number}", mt_rand(20, 400));
            app(StoreAttachmentAction::class)->execute(UploadAttachmentData::fromFile($file), $node, $direction, (int) $entry->id);
        }
        $first = FinancialEntryAttachment::query()->where('entry_id', $entries->first()?->id)->first();
        if ($first !== null) {
            app(RemoveAttachmentAction::class)->execute($node, $direction, $first->entry_id, $first->id);
        }
    }

    /**
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private function image(string $name, int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y += 8) {
            for ($x = 0; $x < $width; $x += 8) {
                $tone = min(255, max(0, (int) (160 * $x / $width) + mt_rand(0, 60)));
                imagefilledrectangle($image, $x, $y, $x + 7, $y + 7, (int) imagecolorallocate($image, $tone, 110, 200 - intdiv($tone, 2)));
            }
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'seed');
        imagejpeg($image, $path, 88);

        return new UploadedFile($path, $name.'.jpg', 'image/jpeg', test: true);
    }

    /** PDF mínimo de uma página, com um comentário que dá o tamanho. */
    private function pdf(string $title, int $kilobytes): UploadedFile
    {
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F 5 0 R >> >> >>',
        ];
        $text = "BT /F 18 Tf 60 760 Td ({$title}) Tj ET";
        $objects[] = '<< /Length '.strlen($text)." >>\nstream\n{$text}\nendstream";
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $body = "%PDF-1.4\n%".str_repeat('0', $kilobytes * 1024)."\n";
        $table = "0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $table .= sprintf("%010d 00000 n \n", strlen($body));
            $body .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $start = strlen($body);
        $path = (string) tempnam(sys_get_temp_dir(), 'seed');
        file_put_contents($path, "{$body}xref\n0 6\n{$table}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$start}\n%%EOF\n");

        return new UploadedFile($path, $title.'.pdf', 'application/pdf', test: true);
    }
}
