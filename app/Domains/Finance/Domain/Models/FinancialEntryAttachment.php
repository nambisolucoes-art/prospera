<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Arquivo privado de um lançamento. O caminho é opaco e nunca sai pela API.
 *
 * @property int $id
 * @property int $entry_id
 * @property string $name
 * @property string $path
 * @property string $mime
 * @property int $bytes
 * @property ?CarbonImmutable $removed_at
 * @property ?int $removed_by
 */
#[Fillable([
    'account_id', 'company_id', 'entry_id', 'name', 'path', 'mime', 'bytes', 'sha256', 'uploaded_by', 'removed_at', 'removed_by',
])]
class FinancialEntryAttachment extends Model implements Auditable
{
    use AuditsChanges;

    public const DISK = 'financial-attachments';

    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_PER_ENTRY = 20;

    /** Tipos aceitos, reconhecidos pelo conteúdo, e a extensão gravada no nome. */
    public const TYPES = [
        'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
    ];

    protected function casts(): array
    {
        return ['bytes' => 'integer', 'removed_at' => 'immutable_datetime'];
    }

    public static function auditType(): string
    {
        return 'financial-attachment';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'company_id' => 'Empresa', 'entry_id' => 'Lançamento', 'name' => 'Nome do arquivo',
            'mime' => 'Tipo', 'bytes' => 'Tamanho', 'sha256' => 'Identificação do conteúdo', 'removed_at' => 'Removido em',
        ];
    }

    public static function unauditedFields(): array
    {
        return [
            'path' => 'Endereço interno do arquivo.',
            'uploaded_by' => 'O registro de auditoria já identifica o autor.',
            'removed_by' => 'O registro de auditoria já identifica o autor.',
        ];
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    public function remove(int $userId): void
    {
        $this->removed_at = CarbonImmutable::now();
        $this->removed_by = $userId;
    }
}
