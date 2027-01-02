<?php

declare(strict_types=1);

namespace App\Domains\Organization\Domain\Enums;

/** De onde vem um arquivo guardado pela conta. */
enum StorageNature: string
{
    case Logo = 'logo';
    case Banner = 'banner';
    case Gallery = 'gallery';
    case EmployeePhoto = 'employee_photo';
    case OgImage = 'og_image';
    case Receivable = 'receivable';
    case Payable = 'payable';
    case Removed = 'removed';
    case ReportLogo = 'report_logo';
    case Unregistered = 'unregistered';

    public function label(): string
    {
        return match ($this) {
            self::Logo => 'Logotipos',
            self::Banner => 'Banners',
            self::Gallery => 'Galeria',
            self::EmployeePhoto => 'Fotos profissionais',
            self::OgImage => 'Imagens de compartilhamento',
            self::Receivable => 'Contas a receber',
            self::Payable => 'Contas a pagar',
            self::Removed => 'Anexos removidos',
            self::ReportLogo => 'Logo dos PDFs',
            self::Unregistered => 'Sem registro',
        };
    }
}
