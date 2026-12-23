<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Une case à cocher placée dans une ligne flex à côté d'un long libellé est rétrécie par le
 * navigateur (13×16 au lieu de 16×16 sur mobile) : chaque case garde sa taille (shrink-0).
 */
class CheckboxSizeTest extends TestCase
{
    public function test_every_checkbox_keeps_its_sixteen_pixel_size(): void
    {
        $checkboxes = 0;
        $offenders = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all('/<input\b(?:->|[^>])*type="checkbox"(?:->|[^>])*>/', $file->getContents(), $matches);

            foreach ($matches[0] as $tag) {
                $checkboxes++;

                if (preg_match('/class="[^"]*\bsize-4\b[^"]*"/', $tag) !== 1 || preg_match('/class="[^"]*\bshrink-0\b[^"]*"/', $tag) !== 1) {
                    $offenders[] = $file->getRelativePathname().' : '.$tag;
                }
            }
        }

        $this->assertGreaterThan(0, $checkboxes);
        $this->assertSame([], $offenders, 'Case à cocher sans size-4 et shrink-0.');
    }
}
