<?php

namespace Tests\Unit;

use App\Services\ImageSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageSanitizerTest extends TestCase
{
    public function test_strips_embedded_php_payload_from_polyglot_png(): void
    {
        Storage::fake('public');

        $fakePng = UploadedFile::fake()->image('logo.png', 20, 20);
        $rawWithPayload = file_get_contents($fakePng->getRealPath()).'<?php echo "PWNED"; ?>';

        $tmpPath = tempnam(sys_get_temp_dir(), 'poly_');
        file_put_contents($tmpPath, $rawWithPayload);
        $polyglot = new UploadedFile($tmpPath, 'logo.png', 'image/png', null, true);

        try {
            $stored = ImageSanitizer::storeSanitized($polyglot, 'images');
            $this->assertNotNull($stored);
            $this->assertStringEndsWith('.png', $stored);

            $savedBytes = Storage::disk('public')->get($stored);
            $this->assertStringNotContainsString('<?php', $savedBytes);
            $this->assertNotFalse(@getimagesizefromstring($savedBytes));
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_rejects_raw_php_file(): void
    {
        Storage::fake('public');

        $tmpPath = tempnam(sys_get_temp_dir(), 'php_');
        file_put_contents($tmpPath, '<?php system($_GET["cmd"]); ?>');
        $fake = new UploadedFile($tmpPath, 'shell.jpg', 'image/jpeg', null, true);

        try {
            $stored = ImageSanitizer::storeSanitized($fake, 'images');
            $this->assertNull($stored);
            $this->assertEmpty(Storage::disk('public')->allFiles());
        } finally {
            @unlink($tmpPath);
        }
    }
}
