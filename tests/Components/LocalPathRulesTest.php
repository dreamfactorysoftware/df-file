<?php

namespace DreamFactory\Core\File\Tests\Components;

use DreamFactory\Core\Exceptions\BadRequestException;
use DreamFactory\Core\Exceptions\ServiceUnavailableException;
use DreamFactory\Core\File\Components\LocalFileSystem;
use DreamFactory\Core\File\Components\LocalPathRules;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

class LocalPathRulesTest extends TestCase
{
    private string $app;

    private ?Container $previous = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previous = Container::getInstance();
        $container = new Container();
        Container::setInstance($container);
        $container->instance('config', new Repository(['df' => ['scripting' => ['disable' => null]]]));
        $this->app = sys_get_temp_dir() . '/df-path-rules-' . getmypid() . '-' . bin2hex(random_bytes(3));
        foreach (['public/static', 'storage/app', 'vendor/acme', 'config', 'outside'] as $dir) {
            mkdir($this->app . '/' . $dir, 0777, true);
        }
        LocalPathRules::setApplicationPaths([
            'base'    => $this->app,
            'public'  => $this->app . '/public',
            'storage' => [$this->app . '/storage'],
        ]);
    }

    protected function tearDown(): void
    {
        LocalPathRules::setApplicationPaths(null);
        exec('rm -rf ' . escapeshellarg($this->app));
        Container::setInstance($this->previous);
        parent::tearDown();
    }

    public static function serverNames(): array
    {
        return [
            ['x.php'], ['X.PHP'], ['x.pHp'], ['x.php5'], ['x.php7'], ['x.phtml'], ['x.pht'], ['x.phar'],
            ['x.phps'], ['x.php.'], ['x.php '], ['x.php...'], ["x.php\0.jpg"], ['x.php::$DATA'],
            ['x.php.jpg'], ['x.jpg.php'], ['.htaccess'], ['.HTACCESS'], ['.htpasswd'], ['.user.ini'],
            ['web.config'], ['dir/sub/x.php'], ['dir\\x.php'],
        ];
    }

    public static function ordinaryNames(): array
    {
        return [
            ['index.html'], ['app.js'], ['style.css'], ['logo.png'], ['data.json'], ['readme'], ['php'],
            ['php.txt'], ['my.photo.jpg'], ['.well-known'], ['notes.phpx'], ['config.ini'], ['archive.zip'],
        ];
    }

    #[DataProvider('serverNames')]
    public function testServerFileNames(string $name): void
    {
        $this->assertTrue(LocalPathRules::isServerFileName($name), $name);
    }

    #[DataProvider('ordinaryNames')]
    public function testOrdinaryFileNames(string $name): void
    {
        $this->assertFalse(LocalPathRules::isServerFileName($name), $name);
    }

    public function testRootFoldersInsideApplicationCode(): void
    {
        foreach (['', '/vendor', '/vendor/acme', '/config', '/app', '/storage/../config', '/public/../vendor'] as $suffix) {
            $this->assertNotNull(LocalPathRules::rootFolderRestriction($this->app . $suffix), "'$suffix'");
        }
    }

    public function testReservedStorageFolders(): void
    {
        foreach (['/storage', '/storage/', '/storage/framework', '/storage/framework/views', '/storage/databases',
                     '/storage/scripting', '/storage/app/../framework/cache'] as $suffix) {
            $this->assertNotNull(LocalPathRules::rootFolderRestriction($this->app . $suffix), "'$suffix'");
        }
        $this->assertNull(LocalPathRules::rootFolderRestriction($this->app . '/storage/frameworks'));
        $this->assertNull(LocalPathRules::rootFolderRestriction($this->app . '/storage/app/framework'));
    }

    public function testFileTargetThroughPublicLink(): void
    {
        mkdir($this->app . '/storage/app/public', 0777, true);
        symlink($this->app . '/storage/app/public', $this->app . '/public/storage');
        $this->assertNotNull(LocalPathRules::fileTargetRestriction($this->app . '/storage/app/public/x.php'));
        $this->assertNull(LocalPathRules::fileTargetRestriction($this->app . '/storage/app/other/x.php'));
    }

    public function testRootFoldersAllowed(): void
    {
        foreach (['/storage/app', '/storage/logs', '/storage/wsdl', '/storage/new/folder', '/public', '/public/static'] as $suffix) {
            $this->assertNull(LocalPathRules::rootFolderRestriction($this->app . $suffix), "'$suffix'");
        }
        $this->assertNull(LocalPathRules::rootFolderRestriction(sys_get_temp_dir() . '/df-other-data'));
        $this->assertNull(LocalPathRules::rootFolderRestriction('/mnt/shared/files'));
    }

    public function testRootFoldersAboveApplicationDirectory(): void
    {
        $this->assertNotNull(LocalPathRules::rootFolderRestriction(dirname($this->app)));
        $this->assertNotNull(LocalPathRules::rootFolderRestriction($this->app . '/outside/..'));
        $this->assertNull(LocalPathRules::rootFolderRestriction($this->app . '-sibling'));
    }

    public function testConfiguredStorageFolderOutsideApplication(): void
    {
        $managed = $this->app . '-managed';
        mkdir($managed . '/instance/app', 0777, true);
        LocalPathRules::setApplicationPaths([
            'base'    => $this->app,
            'public'  => $this->app . '/public',
            'storage' => [$this->app . '/storage', $managed . '/instance'],
        ]);
        try {
            $this->assertNull(LocalPathRules::rootFolderRestriction($managed . '/instance/app'));
            $this->assertNull(LocalPathRules::rootFolderRestriction($managed . '/instance/logs'));
            $this->assertNotNull(LocalPathRules::rootFolderRestriction($managed . '/instance'));
            $this->assertNotNull(LocalPathRules::rootFolderRestriction($managed . '/instance/framework/cache'));
            $this->assertNotNull(LocalPathRules::rootFolderRestriction($managed));
            $this->assertNull(LocalPathRules::rootFolderRestriction($managed . '/other'));
        } finally {
            exec('rm -rf ' . escapeshellarg($managed));
        }
    }

    public function testWindowsPaths(): void
    {
        LocalPathRules::setApplicationPaths([
            'base'    => 'C:\\inetpub\\dreamfactory',
            'public'  => 'C:\\inetpub\\dreamfactory\\public',
            'storage' => ['C:\\inetpub\\dreamfactory\\storage'],
        ]);
        foreach (['c:\\InetPub\\DreamFactory\\vendor', 'C:/inetpub/dreamfactory/config', 'C:\\inetpub',
                     'c:\\', 'C:\\inetpub\\dreamfactory\\storage\\framework', 'C:\\inetpub\\dreamfactory\\STORAGE',
                     'C:\\inetpub\\dreamfactory\\storage\\app\\..\\..\\app'] as $root) {
            $this->assertNotNull(LocalPathRules::rootFolderRestriction($root), $root);
        }
        foreach (['C:\\inetpub\\dreamfactory\\storage\\app', 'c:\\inetpub\\dreamfactory\\Storage\\uploads',
                     'C:\\inetpub\\dreamfactory\\public\\site', 'D:\\data\\files', 'Z:\\', '\\\\server\\share'] as $root) {
            $this->assertNull(LocalPathRules::rootFolderRestriction($root), $root);
        }
        $this->assertNotNull(LocalPathRules::fileTargetRestriction('c:\\inetpub\\dreamfactory\\PUBLIC\\x.php'));
        $this->assertNull(LocalPathRules::fileTargetRestriction('C:\\inetpub\\dreamfactory\\public\\x.html'));
        $this->assertNull(LocalPathRules::fileTargetRestriction('D:\\data\\x.php'));
    }

    public function testRootFolderThroughLinkIsResolved(): void
    {
        symlink($this->app . '/vendor', $this->app . '/storage/app/link');
        $this->assertNotNull(LocalPathRules::rootFolderRestriction($this->app . '/storage/app/link'));
        $this->assertNotNull(LocalPathRules::rootFolderRestriction($this->app . '/storage/app/link/acme'));
    }

    public function testApplicationDirectoriesCanBeAllowed(): void
    {
        LocalPathRules::setApplicationPaths([
            'base'    => $this->app,
            'public'  => $this->app . '/public',
            'storage' => [$this->app . '/storage'],
            'allow_application_directories' => true,
        ]);
        $this->assertNull(LocalPathRules::rootFolderRestriction($this->app . '/vendor'));
    }

    public function testRootFoldersWhileAllScriptingIsDisabled(): void
    {
        LocalPathRules::checkRootFolderAvailable($this->app . '/outside');
        LocalPathRules::checkRootFolderAvailable('/proc');

        config(['df.scripting.disable' => 'all']);
        foreach (['/storage/app', '/storage/app/uploads', '/storage/logs', '/storage/app/new/folder'] as $suffix) {
            LocalPathRules::checkRootFolderAvailable($this->app . $suffix);
            $this->assertNull(LocalPathRules::rootFolderRestriction($this->app . $suffix), "'$suffix'");
        }
        symlink($this->app . '/outside', $this->app . '/storage/app/link');
        $storage = realpath($this->app . '/storage');
        foreach ([$this->app . '/outside', $this->app . '/public/static', $this->app . '/storage/app/../../outside',
                     $this->app . '/storage/app/link', $this->app . '/storage/app/link/sub', '/proc', '/var/tmp'] as $root) {
            try {
                LocalPathRules::checkRootFolderAvailable($root);
                $this->fail("refused: $root");
            } catch (ServiceUnavailableException $ex) {
                $this->assertSame(
                    'A local file service root folder outside the storage folder is not available while all ' .
                    "scripting is disabled for this instance. Use a folder inside $storage, such as $storage/app.",
                    $ex->getMessage()
                );
                $this->assertSame(503, $ex->getStatusCode());
            }
        }

        LocalPathRules::setApplicationPaths([
            'base'    => $this->app,
            'public'  => $this->app . '/public',
            'storage' => [$this->app . '/storage'],
            'allow_application_directories' => true,
        ]);
        $this->assertNotNull(LocalPathRules::rootFolderRestriction($this->app . '/storage/framework'));
        $this->assertNotNull(LocalPathRules::rootFolderRestriction($this->app . '/vendor'));
        config(['df.scripting.disable' => 'php']);
        $this->assertNull(LocalPathRules::rootFolderRestriction($this->app . '/storage/framework'));
    }

    public function testFileTargets(): void
    {
        $this->assertNotNull(LocalPathRules::fileTargetRestriction($this->app . '/public/x.php'));
        $this->assertNotNull(LocalPathRules::fileTargetRestriction($this->app . '/public/static/.user.ini'));
        $this->assertNotNull(LocalPathRules::fileTargetRestriction($this->app . '/public/new/dir/a.phtml'));
        $this->assertNull(LocalPathRules::fileTargetRestriction($this->app . '/public/static/index.html'));
        $this->assertNull(LocalPathRules::fileTargetRestriction($this->app . '/storage/app/scripts/job.php'));
        $this->assertNull(LocalPathRules::fileTargetRestriction($this->app . '/outside/x.php'));
    }

    public function testFileTargetThroughLinkIsResolved(): void
    {
        symlink($this->app . '/public', $this->app . '/storage/app/site');
        $this->assertNotNull(LocalPathRules::fileTargetRestriction($this->app . '/storage/app/site/x.php'));
        $this->assertNull(LocalPathRules::fileTargetRestriction($this->app . '/storage/app/site/x.html'));
    }

    public function testFileTargetThroughLinkWithOrdinaryName(): void
    {
        file_put_contents($this->app . '/public/x.php', 'x');
        symlink($this->app . '/public/x.php', $this->app . '/storage/app/page.txt');
        symlink($this->app . '/public/new.php', $this->app . '/storage/app/later.txt');
        symlink('../../public/rel.php', $this->app . '/storage/app/relative.txt');
        $this->assertNotNull(LocalPathRules::fileTargetRestriction($this->app . '/storage/app/page.txt'));
        $this->assertNotNull(LocalPathRules::fileTargetRestriction($this->app . '/storage/app/later.txt'));
        $this->assertNotNull(LocalPathRules::fileTargetRestriction($this->app . '/storage/app/relative.txt'));
    }

    public function testWritesIntoPublicFolder(): void
    {
        $fs = new LocalFileSystem($this->app . '/public');
        $fs->writeFile('static', 'page.html', '<p>ok</p>');
        $this->assertFileExists($this->app . '/public/static/page.html');

        foreach (['x.php', 'a.php.txt', '.htaccess', '.user.ini'] as $name) {
            try {
                $fs->writeFile('static', $name, 'x');
                $this->fail("$name was written");
            } catch (BadRequestException $e) {
                $this->assertFileDoesNotExist($this->app . '/public/static/' . $name);
            }
        }

        $tmp = tempnam(sys_get_temp_dir(), 'dfu');
        file_put_contents($tmp, 'x');
        try {
            $fs->moveFile('static', 'upload.php', $tmp);
            $this->fail('move was allowed');
        } catch (BadRequestException $e) {
            $this->assertFileDoesNotExist($this->app . '/public/static/upload.php');
        }
        @unlink($tmp);

        try {
            $fs->copyFile('static', 'copy.php', 'static', 'page.html');
            $this->fail('copy was allowed');
        } catch (BadRequestException $e) {
            $this->assertFileDoesNotExist($this->app . '/public/static/copy.php');
        }
    }

    public function testWritesIntoStorageFolder(): void
    {
        $fs = new LocalFileSystem($this->app . '/storage/app');
        $fs->createFolder('', 'scripts/');
        $fs->writeFile('', 'scripts/job.php', '<?php return 1;');
        $this->assertFileExists($this->app . '/storage/app/scripts/job.php');
    }

    public function testFolderCopyIntoPublicFolder(): void
    {
        mkdir($this->app . '/storage/app/bundle/sub', 0777, true);
        file_put_contents($this->app . '/storage/app/bundle/sub/x.php', 'x');
        $fs = new LocalFileSystem($this->app);
        $this->expectException(BadRequestException::class);
        $fs->copyFolder('public', 'bundle/', 'storage/app', 'bundle/');
    }

    public function testFolderCopyIntoLinkedSubfolder(): void
    {
        mkdir($this->app . '/storage/app/bundle', 0777, true);
        file_put_contents($this->app . '/storage/app/bundle/x.php', 'x');
        mkdir($this->app . '/storage/app/copy', 0777, true);
        symlink($this->app . '/public/static', $this->app . '/storage/app/copy/web');
        $fs = new LocalFileSystem($this->app . '/storage/app');

        $fs->copyFolder('', 'copy/plain/', '', 'bundle/');
        $this->assertFileExists($this->app . '/storage/app/copy/plain/x.php');

        try {
            $fs->copyFolder('', 'copy/web/', '', 'bundle/');
            $this->fail('copy into the linked folder was allowed');
        } catch (BadRequestException $e) {
            $this->assertFileDoesNotExist($this->app . '/public/static/x.php');
        }
    }

    public function testFolderCopyWithoutServerFilesIntoPublicFolder(): void
    {
        mkdir($this->app . '/storage/app/site/css', 0777, true);
        file_put_contents($this->app . '/storage/app/site/index.html', 'x');
        file_put_contents($this->app . '/storage/app/site/css/app.css', 'x');
        $fs = new LocalFileSystem($this->app);
        $fs->copyFolder('public', 'site/', 'storage/app', 'site/');
        $this->assertFileExists($this->app . '/public/site/css/app.css');
    }

    public function testZipExtractIntoPublicFolder(): void
    {
        $zipFile = $this->app . '/outside/bundle.zip';
        $zip = new \ZipArchive();
        $zip->open($zipFile, \ZipArchive::CREATE);
        $zip->addFromString('index.html', 'x');
        $zip->addFromString('lib/run.php', 'x');
        $zip->close();
        file_put_contents($this->app . '/public/static/keep.html', 'x');

        $zip->open($zipFile);
        $fs = new LocalFileSystem($this->app . '/public');
        try {
            $fs->extractZipFile('', 'static/', $zip, true);
            $this->fail('zip with a server file was extracted');
        } catch (BadRequestException $e) {
            // nothing cleaned out or written
            $this->assertFileExists($this->app . '/public/static/keep.html');
            $this->assertFileDoesNotExist($this->app . '/public/static/index.html');
        }

        $fs = new LocalFileSystem($this->app . '/storage/app');
        $fs->extractZipFile('', 'bundle/', $zip);
        $this->assertFileExists($this->app . '/storage/app/bundle/lib/run.php');
        $zip->close();
    }
}
