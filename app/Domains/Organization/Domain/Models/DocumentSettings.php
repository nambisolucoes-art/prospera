<?php

declare(strict_types=1);

namespace App\Domains\Organization\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Cabeçalho dos PDFs e texto do recibo de uma conta. Campo nulo usa o padrão do sistema.
 *
 * @property int $id
 * @property int $account_id
 * @property string|null $header
 * @property string|null $receipt_text
 * @property string|null $logo_path
 * @property string|null $logo_name
 */
#[Fillable(['account_id', 'header', 'receipt_text', 'logo_path', 'logo_name'])]
class DocumentSettings extends Model implements Auditable
{
    use AuditsChanges;

    public const DISK = 'document-logos';

    public static function auditType(): string
    {
        return 'document-settings';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'header' => 'Cabeçalho dos PDFs', 'receipt_text' => 'Texto do recibo', 'logo_name' => 'Logo dos PDFs',
        ];
    }

    public static function unauditedFields(): array
    {
        return ['logo_path' => 'Endereço interno do arquivo.'];
    }

    public function auditLabel(): string
    {
        return 'Recibos e documentos';
    }
}
