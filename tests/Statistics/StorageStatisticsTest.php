<?php

namespace DreamFactory\Core\File\Tests\Statistics;

use DreamFactory\Core\Contracts\FileServiceInterface;
use DreamFactory\Core\Contracts\ServiceInterface;
use DreamFactory\Core\File\Http\Controllers\StorageController;
use DreamFactory\Core\Statistics\StatContext;
use DreamFactory\Core\Testing\TestCase;
use ServiceManager;
use Symfony\Component\HttpFoundation\StreamedResponse;

interface StatsTestFileService extends FileServiceInterface, ServiceInterface
{
    public function getServiceId();
}

/**
 * Public file requests record their file service for request statistics.
 */
class StorageStatisticsTest extends TestCase
{
    public function stage()
    {
        // no database needed
    }

    public function setUp(): void
    {
        if (!class_exists(StatContext::class)) {
            $this->markTestSkipped('The installed df-core has no request statistics.');
        }
        parent::setUp();
        StatContext::reset();
    }

    public function tearDown(): void
    {
        if (class_exists(StatContext::class)) {
            StatContext::reset();
        }
        parent::tearDown();
    }

    /** Lets ServiceManager::getService() return $service. */
    private function serviceManagerReturns(string $name, $service): void
    {
        ServiceManager::swap(new class($name, $service) {
            public function __construct(private string $name, private $service)
            {
            }

            public function getService($name)
            {
                return $name === $this->name ? $this->service : null;
            }
        });
    }

    private function fileService(bool $public)
    {
        $svc = $this->createMock(StatsTestFileService::class);
        $svc->method('getServiceId')->willReturn(4);
        $svc->method('getName')->willReturn('files');
        $svc->method('getType')->willReturn('local_file');
        $svc->method('isPublicPath')->willReturn($public);

        return $svc;
    }

    public function testPublicFileRequestRecordsTheFileService()
    {
        $this->serviceManagerReturns('files', $this->fileService(true));

        $response = (new StorageController())->streamFile('Files', 'logo.png');

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $snap = StatContext::snapshot();
        $this->assertSame([4, 'files', 'local_file', ''], $snap['entry']);
        $this->assertTrue($snap['reached']);
    }

    public function testPrivatePathStillRecordsTheFileService()
    {
        $this->serviceManagerReturns('files', $this->fileService(false));

        $response = (new StorageController())->streamFile('files', 'private/a.txt');

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame([4, 'files', 'local_file', ''], StatContext::snapshot()['entry']);
    }

    public function testOtherServiceTypesRecordNoService()
    {
        $this->serviceManagerReturns('db', $this->createMock(ServiceInterface::class));

        $response = (new StorageController())->streamFile('db', 'x');

        $this->assertSame(400, $response->getStatusCode());
        $snap = StatContext::snapshot();
        $this->assertNull($snap['entry']);
        $this->assertFalse($snap['reached']);
    }
}
