<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Data\Documents;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Logo enviado, redesenhado como PNG RGB sobre fundo branco: é o formato que o motor de PDF lê sem decodificar.
 * Redesenhar também descarta qualquer conteúdo escondido no arquivo.
 */
final readonly class ReportLogoData
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** Evita abrir na memória uma imagem pequena no disco e enorme em pontos. */
    private const MAX_PIXELS = 16_000_000;

    /** O dobro da área impressa, para sair nítido. */
    private const WIDTH = 720;

    private const HEIGHT = 480;

    private function __construct(public string $png, public string $name) {}

    public static function fromFile(?UploadedFile $file): self
    {
        if ($file === null || ($file->isValid() && $file->getSize() === 0)) {
            throw self::refused('Escolha uma imagem PNG ou JPG de até 2 MB.');
        }
        if (! $file->isValid() || $file->getSize() > self::MAX_BYTES) {
            throw self::refused($file->getError() === UPLOAD_ERR_PARTIAL ? 'O envio foi interrompido. Tente de novo.' : 'A imagem passa de 2 MB.');
        }
        $path = (string) $file->getRealPath();
        $size = @getimagesize($path);
        if ($size === false || ! in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw self::refused('Envie uma imagem PNG ou JPG.');
        }
        [$width, $height] = $size;
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw self::refused('A imagem é grande demais. Use até 4.000 x 4.000 pontos.');
        }
        $source = @imagecreatefromstring((string) file_get_contents($path));
        if ($source === false) {
            throw self::refused('Não foi possível ler a imagem. Salve de novo em PNG ou JPG.');
        }

        $scale = min(1, self::WIDTH / $width, self::HEIGHT / $height);
        $target = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);
        imagesavealpha($target, false);
        imageinterlace($target, false);
        ob_start();
        imagepng($target, null, 9);

        return new self((string) ob_get_clean(), self::name($file->getClientOriginalName()));
    }

    private static function name(string $original): string
    {
        $base = preg_replace('/[\p{C}\/\\\\"<>|:*?]+/u', ' ', basename(str_replace('\\', '/', mb_scrub($original, 'UTF-8')))) ?? '';

        return mb_substr(trim($base) === '' ? 'Logo' : trim($base), 0, 150);
    }

    private static function refused(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
