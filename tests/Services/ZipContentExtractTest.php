<?php

namespace DreamFactory\Core\File\Tests\Services;

use DreamFactory\Core\File\Services\LocalFileService;
use DreamFactory\Core\Testing\TestCase;

/**
 * Zip content posted with extract=true (X-File-Name uploads) is unpacked through a
 * generated temporary file, which is removed afterwards.
 */
class ZipContentExtractTest extends TestCase
{
    protected static $staged = true;

    private string $root;

    private string $marker;

    public function setUp(): void
    {
        parent::setUp();
        $id = getmypid() . '-' . bin2hex(random_bytes(3));
        $this->root = sys_get_temp_dir() . '/df-zip-content-' . $id;
        $this->marker = sys_get_temp_dir() . '/df-zip-name-' . $id;
        mkdir($this->root . '/dest', 0777, true);
        mkdir($this->marker, 0777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root) . ' ' . escapeshellarg($this->marker));
        parent::tearDown();
    }

    public function testExtractsWhenFileNameHasFolders(): void
    {
        $before = $this->temporaryZipFiles();
        $result = $this->postZipContent('no-such-folder/' . basename($this->marker) . '/site.zip',
            ['index.html' => '<p>hi</p>', 'css/site.css' => 'p{}'], true);

        $this->assertSame('dest/', $result['path']);
        $this->assertSame('<p>hi</p>', file_get_contents($this->root . '/dest/index.html'));
        $this->assertSame('p{}', file_get_contents($this->root . '/dest/css/site.css'));
        $this->assertSame([], array_diff(scandir($this->marker), ['.', '..']));
        $this->assertFileDoesNotExist(sys_get_temp_dir() . '/no-such-folder');
        $this->assertSame($before, $this->temporaryZipFiles());
    }

    public function testRefusedZipLeavesNoTemporaryFileAndKeepsFolder(): void
    {
        file_put_contents($this->root . '/dest/keep.txt', 'kept');
        $before = $this->temporaryZipFiles();
        try {
            $this->postZipContent(basename($this->marker) . '/upload.zip',
                ['ok.txt' => 'ok', '../up.txt' => 'up'], true);
            $this->fail('Zip with a parent folder entry was extracted.');
        } catch (\Exception $ex) {
            $this->assertStringContainsString('../up.txt', $ex->getMessage());
        }

        $this->assertSame([], array_diff(scandir($this->marker), ['.', '..']));
        $this->assertSame($before, $this->temporaryZipFiles());
        $this->assertSame('kept', file_get_contents($this->root . '/dest/keep.txt'));
        $this->assertFileDoesNotExist($this->root . '/dest/ok.txt');
        $this->assertFileDoesNotExist($this->root . '/up.txt');
    }

    private function postZipContent(string $fileName, array $entries, bool $clean): array
    {
        $zipFile = tempnam(sys_get_temp_dir(), 'dftest');
        $zip = new \ZipArchive();
        $zip->open($zipFile, \ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $content = file_get_contents($zipFile);
        unlink($zipFile);

        $service = new LocalFileService([
            'name'   => 'ziptest',
            'config' => ['container' => $this->root],
        ]);
        $method = new \ReflectionMethod($service, 'handleFileContent');

        return $method->invoke($service, 'dest/', $fileName, $content, 'application/zip', true, $clean, false);
    }

    private function temporaryZipFiles(): array
    {
        return glob(sys_get_temp_dir() . '/dfzip*') ?: [];
    }
}
