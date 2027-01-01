<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use LogicException;
use RuntimeException;

/**
 * Motor de PDF do Prospera: página A4 em pé ou deitada, texto em Helvetica, linhas, faixas e imagens PNG, sem dependências externas.
 *
 * As coordenadas partem do canto superior esquerdo, em pontos. Cada página é comprimida ao fechar, as faixas da página
 * saem num único preenchimento e a fonte só é declarada quando muda. Assim o arquivo e a memória crescem pouco.
 */
final class PdfDocument
{
    public const WIDTH = 595;

    public const HEIGHT = 842;

    private const BAND_COLOR = '0.878 0.871 0.871 rg';

    /** @var array<int,string> Corpo de cada objeto, pelo número. */
    private array $objects = [];

    /** @var list<array{content:int,images:array<string,int>}> */
    private array $pages = [];

    /** @var array<string,array{id:int,width:int,height:int}> */
    private array $images = [];

    /** @var array<string,int> */
    private array $pageImages = [];

    /** @var list<int> Primeira página de cada documento, quando o arquivo reúne vários. */
    private array $sections = [];

    private bool $open = false;

    private string $bands = '';

    private string $lines = '';

    private string $text = '';

    private string $drawings = '';

    private string $font = '';

    public readonly int $width;

    public readonly int $height;

    public function __construct(private readonly string $title, bool $landscape = false)
    {
        [$this->width, $this->height] = $landscape ? [self::HEIGHT, self::WIDTH] : [self::WIDTH, self::HEIGHT];
        // 1 a 4 são reservados: catálogo, árvore de páginas e as duas fontes.
        $this->objects = [1 => '', 2 => '', 3 => self::fontObject('Helvetica'), 4 => self::fontObject('Helvetica-Bold')];
    }

    public static function encode(string $text): string
    {
        $encoded = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        return (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $encoded);
    }

    /** Abre um documento em página própria, com numeração recomeçada. */
    public function startDocument(): void
    {
        $this->addPage();
        $this->sections[] = count($this->pages);
    }

    public function addPage(): void
    {
        $this->closePage();
        $this->open = true;
    }

    /** @param string $text Texto em Windows-1252, como devolvido por encode(). */
    public function text(
        float $x,
        float $baseline,
        string $text,
        float $size,
        bool $bold = false,
        bool $right = false,
    ): void {
        if ($text === '') {
            return;
        }

        $this->text .= $this->textOperators($x, $baseline, $text, $size, $bold, $right, $this->font);
        $this->font = self::fontKey($size, $bold);
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->lines .= self::number($x1).' '.self::number($this->height - $y1).' m '
            .self::number($x2).' '.self::number($this->height - $y2)." l\n";
    }

    public function box(float $x, float $top, float $width, float $height): void
    {
        $this->lines .= $this->rectangle($x, $top, $width, $height);
    }

    public function band(float $x, float $top, float $width, float $height): void
    {
        $this->bands .= $this->rectangle($x, $top, $width, $height);
    }

    /** Encaixa a imagem na área, sem distorcer, alinhada ao canto superior esquerdo. */
    public function png(string $path, float $x, float $top, float $maxWidth, float $maxHeight): void
    {
        $image = $this->images[$path] ??= $this->embedPng($path);
        $scale = min($maxWidth / $image['width'], $maxHeight / $image['height']);
        $width = $image['width'] * $scale;
        $height = $image['height'] * $scale;
        $name = 'I'.$image['id'];
        $this->pageImages[$name] = $image['id'];
        $this->drawings .= 'q '.self::number($width).' 0 0 '.self::number($height).' '.self::number($x).' '
            .self::number($this->height - $top - $height).' cm /'.$name." Do Q\n";
    }

    /**
     * Quebra o texto em linhas que cabem na largura.
     *
     * @param  string  $text  Texto em Windows-1252.
     * @return non-empty-list<string>
     */
    public static function wrap(string $text, float $width, float $size, bool $bold = false): array
    {
        if (Helvetica::width($text, $size, $bold) <= $width) {
            return [$text];
        }

        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            $candidate = $line === '' ? $word : $line.' '.$word;
            if (Helvetica::width($candidate, $size, $bold) <= $width) {
                $line = $candidate;

                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            while (strlen($word) > 1 && Helvetica::width($word, $size, $bold) > $width) {
                $length = strlen($word) - 1;
                while ($length > 1 && Helvetica::width(substr($word, 0, $length), $size, $bold) > $width) {
                    $length--;
                }
                $lines[] = substr($word, 0, $length);
                $word = substr($word, $length);
            }
            $line = $word;
        }
        $lines[] = $line;

        return $lines;
    }

    /**
     * Fecha o documento. O rodapé à esquerda é um único objeto, compartilhado por todas as páginas.
     *
     * @param  string  $footer  Texto em Windows-1252.
     */
    public function output(string $footer): string
    {
        $this->closePage();
        if ($this->pages === []) {
            throw new LogicException('O documento não tem páginas.');
        }

        $baseline = $this->height - 24.58;
        $shared = $this->addStream($this->footerText(20, $baseline, $footer, false));
        $total = count($this->pages);
        $kids = [];
        $starts = [...($this->sections === [] ? [0] : $this->sections), $total];
        $section = 0;
        foreach ($this->pages as $index => $page) {
            while ($index >= $starts[$section + 1]) {
                $section++;
            }
            $number = $this->addStream($this->footerText(
                $this->width - 20,
                $baseline,
                self::encode('Página '.($index - $starts[$section] + 1).' de '.($starts[$section + 1] - $starts[$section])),
                true,
            ));
            $images = '';
            foreach ($page['images'] as $name => $id) {
                $images .= '/'.$name.' '.$id.' 0 R ';
            }
            $kids[] = $this->add('<</Type/Page/Parent 2 0 R/MediaBox[0 0 '.$this->width.' '.$this->height.']'
                .'/Resources<</Font<</F1 3 0 R/F2 4 0 R>>'.($images === '' ? '' : '/XObject<<'.$images.'>>').'>>'
                .'/Contents['.$page['content'].' 0 R '.$shared.' 0 R '.$number.' 0 R]>>').' 0 R';
        }
        $this->objects[1] = '<</Type/Catalog/Pages 2 0 R/Lang(pt-BR)/ViewerPreferences<</DisplayDocTitle true>>>>';
        $this->objects[2] = '<</Type/Pages/Count '.$total.'/Kids['.implode(' ', $kids).']>>';
        $info = $this->add('<</Title('.self::escape(self::encode($this->title)).')/Producer(Prospera)>>');

        return $this->assemble($info);
    }

    private function closePage(): void
    {
        if (! $this->open) {
            return;
        }

        $content = ($this->bands === '' ? '' : self::BAND_COLOR."\n".$this->bands."f\n0 g\n")
            .$this->drawings
            .($this->lines === '' ? '' : $this->lines."S\n")
            .($this->text === '' ? '' : "BT\n".$this->text."ET\n");
        $this->pages[] = ['content' => $this->addStream($content), 'images' => $this->pageImages];
        $this->bands = $this->lines = $this->text = $this->drawings = $this->font = '';
        $this->pageImages = [];
        $this->open = false;
    }

    private function textOperators(
        float $x,
        float $baseline,
        string $text,
        float $size,
        bool $bold,
        bool $right,
        string $currentFont,
    ): string {
        $font = self::fontKey($size, $bold);
        $left = $right ? $x - Helvetica::width($text, $size, $bold) : $x;

        return ($font === $currentFont ? '' : $font." Tf\n")
            .'1 0 0 1 '.self::number($left).' '.self::number($this->height - $baseline).' Tm ('
            .self::escape($text).") Tj\n";
    }

    private function footerText(float $x, float $baseline, string $text, bool $right): string
    {
        return "BT\n".$this->textOperators($x, $baseline, $text, 7, false, $right, '')."ET\n";
    }

    /**
     * O PDF lê os dados comprimidos do PNG como estão. Por isso o arquivo precisa ser RGB de 8 bits, sem transparência
     * e sem entrelaçamento: nenhum pixel é decodificado a cada emissão.
     *
     * @return array{id:int,width:int,height:int}
     */
    private function embedPng(string $path): array
    {
        $png = file_get_contents($path);
        if ($png === false || ! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw new RuntimeException('Imagem PNG inválida: '.$path);
        }

        /** @var array{width:int,height:int,depth:int,color:int,compression:int,filter:int,interlace:int} $header */
        $header = unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', $png, 16);
        if ($header['depth'] !== 8 || $header['color'] !== 2 || $header['interlace'] !== 0) {
            throw new RuntimeException('Use um PNG RGB de 8 bits, sem transparência: '.$path);
        }

        $data = '';
        for ($offset = 8, $size = strlen($png); $offset + 8 <= $size;) {
            /** @var array{length:int} $chunk */
            $chunk = unpack('Nlength', $png, $offset);
            if (substr($png, $offset + 4, 4) === 'IDAT') {
                $data .= substr($png, $offset + 8, $chunk['length']);
            }
            $offset += $chunk['length'] + 12;
        }

        $id = $this->add('<</Type/XObject/Subtype/Image/Width '.$header['width'].'/Height '.$header['height']
            .'/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/FlateDecode/DecodeParms<</Predictor 15/Colors 3/Columns '
            .$header['width'].'>>/Length '.strlen($data).">>\nstream\n".$data."\nendstream");

        return ['id' => $id, 'width' => $header['width'], 'height' => $header['height']];
    }

    private function add(string $body): int
    {
        $this->objects[] = $body;

        return (int) array_key_last($this->objects);
    }

    private function addStream(string $content): int
    {
        $data = (string) gzcompress($content);

        return $this->add('<</Filter/FlateDecode/Length '.strlen($data).">>\nstream\n".$data."\nendstream");
    }

    private function assemble(int $info): string
    {
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $table = "0000000000 65535 f \n";
        foreach ($this->objects as $id => $body) {
            $table .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= $id." 0 obj\n".$body."\nendobj\n";
        }
        $start = strlen($pdf);
        $size = count($this->objects) + 1;

        return $pdf."xref\n0 ".$size."\n".$table.'trailer<</Size '.$size.'/Root 1 0 R/Info '.$info." 0 R>>\nstartxref\n"
            .$start."\n%%EOF\n";
    }

    private static function fontObject(string $name): string
    {
        return '<</Type/Font/Subtype/Type1/BaseFont/'.$name.'/Encoding/WinAnsiEncoding>>';
    }

    private static function fontKey(float $size, bool $bold): string
    {
        return ($bold ? '/F2 ' : '/F1 ').self::number($size);
    }

    private function rectangle(float $x, float $top, float $width, float $height): string
    {
        return self::number($x).' '.self::number($this->height - $top - $height).' '
            .self::number($width).' '.self::number($height)." re\n";
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    private static function number(float $value): string
    {
        return (string) round($value, 2);
    }
}
