<?php

namespace BiztechEG\EasyPdfWord\Tests\Unit;

use BiztechEG\EasyPdfWord\EasyPdfWord;
use BiztechEG\EasyPdfWord\Support\DocContext;
use BiztechEG\EasyPdfWord\Tests\Concerns\BuiltInServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Images from user data reach the engines only as checked data URIs. */
class ImageSourceTest extends TestCase
{
    use BuiltInServer;

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><image xlink:href="http://127.0.0.1/x.png" width="9" height="9"/></svg>';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC';

    public static function disguisedSvgs(): array
    {
        return [
            'labelled png' => ['data:image/png;base64,'.base64_encode(self::SVG)],
            'png with a parameter' => ['data:image/png;x=y;base64,'.base64_encode(self::SVG)],
            'labelled gif' => ['data:image/gif;base64,'.base64_encode(self::SVG)],
            'svg with a charset' => ['data:image/svg+xml;charset=utf-8;base64,'.base64_encode(self::SVG)],
            'upper case' => ['DATA:IMAGE/PNG;BASE64,'.base64_encode(self::SVG)],
        ];
    }

    #[DataProvider('disguisedSvgs')]
    public function test_svgs_under_another_type_are_still_checked(string $source): void
    {
        $this->assertNull($this->context()->image($source));
    }

    public function test_data_uris_are_rebuilt_with_their_real_type(): void
    {
        $this->assertSame('data:image/png;base64,'.self::PNG, $this->context()->image('data:image/jpeg;x=y;base64,'.self::PNG));
    }

    public function test_data_uris_that_are_not_images_are_refused(): void
    {
        $this->assertNull($this->context()->image('data:image/png;base64,'.base64_encode('not an image')));
        $this->assertNull($this->context()->image('data:text/html;base64,'.self::PNG));
    }

    public function test_allowed_urls_are_fetched_for_every_engine(): void
    {
        $host = $this->server();

        $this->assertSame('data:image/png;base64,'.self::PNG, $this->context(['127.0.0.1'])->image("http://{$host}/logo.png"));
    }

    public function test_remote_svgs_that_point_outside_themselves_are_refused(): void
    {
        $host = $this->server();

        $this->assertNull($this->context(['127.0.0.1'])->image("http://{$host}/outside.svg"));
    }

    public function test_remote_redirects_are_not_followed(): void
    {
        $host = $this->server();

        $this->assertNull($this->context(['127.0.0.1'])->image("http://{$host}/moved"));
    }

    public function test_urls_of_other_hosts_are_not_fetched(): void
    {
        $this->assertNull($this->context(['cdn.example.com'])->image('http://127.0.0.1/logo.png'));
    }

    public function test_the_developer_is_told_when_an_image_is_left_out(): void
    {
        $warnings = [];
        $warn = function (string $message) use (&$warnings) {
            $warnings[] = $message;
        };

        $this->assertNull($this->context(warn: $warn)->image(__DIR__."/../fixtures/missing\n.png"));
        $this->assertNull($this->context(warn: $warn)->image(__FILE__));
        $this->assertNull($this->context(warn: $warn)->image('https://example.com/logo.png'));

        $this->assertSame([
            'easy-pdf-word: image ['.__FILE__.'] was left out: it is outside the folders in the images.paths setting.',
            'easy-pdf-word: image [https://example.com/logo.png] was left out: its host is not allowed in the images.remote setting.',
        ], $warnings);
    }

    public function test_a_local_logo_outside_the_allowed_folders_is_reported_from_plain_php(): void
    {
        $warnings = [];
        $logo = sys_get_temp_dir().'/easy-pdf-word-logo.png';
        file_put_contents($logo, base64_decode(self::PNG));

        try {
            $docs = EasyPdfWord::create(['theme' => ['logo' => $logo]], ['warn' => function (string $message) use (&$warnings) {
                $warnings[] = $message;
            }]);
            $docs->template('letter', $docs->templates()->get('letter')->sample())->toHtml();
        } finally {
            unlink($logo);
        }

        $this->assertSame(["easy-pdf-word: image [{$logo}] was left out: it is outside the folders in the images.paths setting."], $warnings);
    }

    /**
     * A PNG whose header says it is $width x $height. Small, but an engine or
     * GD would decode it to 4 bytes a pixel.
     */
    public static function pngHeader(int $width, int $height): string
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0)).$chunk('IDAT', gzcompress('')).$chunk('IEND', '');
    }

    /** A 1 KB BMP of $width x $height pixels: RLE8, with nothing but "end of bitmap". */
    public static function bmpBomb(int $width, int $height): string
    {
        $palette = str_repeat("\0", 1024);
        $pixels = "\x00\x01";
        $offset = 14 + 40 + strlen($palette);

        return 'BM'.pack('VvvV', $offset + strlen($pixels), 0, 0, $offset)
            .pack('VllvvVVllVV', 40, $width, $height, 1, 8, 1, strlen($pixels), 2835, 2835, 256, 0)
            .$palette.$pixels;
    }

    public function test_images_with_more_pixels_than_the_limit_are_left_out(): void
    {
        $warnings = [];
        $warn = function (string $message) use (&$warnings) {
            $warnings[] = $message;
        };

        $this->assertNull($this->context(warn: $warn)->image('data:image/png;base64,'.base64_encode(self::pngHeader(20000, 20000))));
        $this->assertNull($this->context(warn: $warn)->image('data:image/bmp;base64,'.base64_encode(self::bmpBomb(20000, 20000))));
        $this->assertCount(2, $warnings);
        $this->assertStringContainsString('it is 20000 x 20000 pixels, more than the images.max_pixels setting (25000000)', $warnings[0]);

        // A 5000 x 5000 image is 25 million pixels: still allowed.
        $this->assertNotNull($this->context()->image('data:image/png;base64,'.base64_encode(self::pngHeader(5000, 5000))));
    }

    public function test_the_pixel_limit_can_be_changed_or_turned_off(): void
    {
        $big = 'data:image/png;base64,'.base64_encode(self::pngHeader(20000, 20000));

        $this->assertNotNull($this->context(maxPixels: null)->image($big));
        $this->assertNull($this->context(maxPixels: 1000)->image('data:image/png;base64,'.base64_encode(self::pngHeader(40, 40))));
        $this->assertNotNull($this->context(maxPixels: 1000)->image('data:image/png;base64,'.self::PNG));
    }

    public function test_the_pixel_limit_applies_to_local_files(): void
    {
        $dir = sys_get_temp_dir().'/easy-pdf-word-pixels-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/big.png', self::pngHeader(20000, 20000));
        $warnings = [];

        try {
            $context = new DocContext('en', 'ltr', 'cairo', [], 'latin', 'mpdf', imagePaths: [$dir], warn: function (string $message) use (&$warnings) {
                $warnings[] = $message;
            });

            $this->assertNull($context->image($dir.'/big.png'));
        } finally {
            unlink($dir.'/big.png');
            rmdir($dir);
        }

        $this->assertStringContainsString('more than the images.max_pixels setting', $warnings[0] ?? '');
    }

    public function test_the_pixel_limit_is_read_from_the_settings(): void
    {
        $big = 'data:image/png;base64,'.base64_encode(self::pngHeader(20000, 20000));
        $html = fn (array $config) => EasyPdfWord::create($config, ['warn' => fn () => null])->make()->image($big)->toHtml();

        $this->assertStringNotContainsString('<img', $html([]));
        $this->assertStringContainsString('<img', $html(['images' => ['max_pixels' => null]]));
    }

    private function context(bool|array $remoteImages = false, ?\Closure $warn = null, ?int $maxPixels = DocContext::MAX_PIXELS): DocContext
    {
        return new DocContext('en', 'ltr', 'cairo', [], 'latin', 'mpdf', imagePaths: [], remoteImages: $remoteImages, warn: $warn, maxPixels: $maxPixels);
    }
}
