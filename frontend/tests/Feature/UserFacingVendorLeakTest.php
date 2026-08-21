<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class UserFacingVendorLeakTest extends TestCase
{
    /** @var list<string> */
    private const FORBIDDEN = [
        'nmap',
        'burp',
        'acunetix',
        'nuclei',
        'zap',
        'xposedornot',
        'haveibeenpwned',
        'sqlite',
        '8001',
        'npcap',
    ];

    public function test_livewire_blades_do_not_expose_forbidden_vendor_tokens(): void
    {
        $bladeRoot = resource_path('views/livewire');
        $files = File::allFiles($bladeRoot);
        $violations = [];

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $content = (string) File::get($file->getPathname());
            $content = preg_replace('/\{\{--.*?--\}\}/s', '', $content) ?? $content;
            $lower = strtolower($content);

            foreach (self::FORBIDDEN as $token) {
                if (str_contains($lower, $token)) {
                    $violations[] = $file->getRelativePathname() . ' → ' . $token;
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Vendor/tool leaks in livewire blades:\n" . implode("\n", $violations)
        );
    }
}
