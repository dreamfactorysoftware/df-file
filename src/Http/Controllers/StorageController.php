<?php

namespace DreamFactory\Core\File\Http\Controllers;

use DreamFactory\Core\Exceptions\BadRequestException;
use DreamFactory\Core\Exceptions\ForbiddenException;
use DreamFactory\Core\Components\DfResponse;
use DreamFactory\Core\Contracts\FileServiceInterface;
use DreamFactory\Core\Http\Controllers\Controller;
use DreamFactory\Core\Statistics\StatContext;
use Log;
use ServiceManager;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StorageController extends Controller
{
    public function streamFile($storage, $path)
    {
        try {
            Log::info('[REQUEST] Storage', [
                'Method'  => 'GET',
                'Service' => $storage,
                'Path'    => $path
            ]);

            $service = ServiceManager::getService(strtolower($storage));
            if (!($service instanceof FileServiceInterface)) {
                throw new BadRequestException('Service requested is not a file storage service.');
            }
            static::markService($service);

            // Check for public paths here
            if (!$service->isPublicPath($path)) {
                throw new ForbiddenException('Access denied, please contact your system administrator.');
            }

            Log::info('[RESPONSE] File stream');

            $response = new StreamedResponse();
            $response->setCallback(function () use ($service, $path) {
                $service->streamFile($path);
            });

            return $response;
        } catch (\Exception $e) {
            $content = $e->getMessage();
            if (empty($status = $e->getCode())) {
                $status = 500;
            }

            $contentType = 'text/html';
            Log::info('[RESPONSE]', ['Status Code' => $status, 'Content-Type' => $contentType]);

            return DfResponse::create($content, $status, ["Content-Type" => $contentType]);
        }
    }

    /**
     * Request statistics (request statistics for administrators and licence reports): this public file request
     * resolved to the file service $service. No-op when the installed df-core has no request statistics.
     */
    protected static function markService($service): void
    {
        if (!class_exists(StatContext::class)) {
            return;
        }
        try {
            $id = method_exists($service, 'getServiceId') ? (int)$service->getServiceId() : 0;
            StatContext::service($id, (string)$service->getName(), (string)$service->getType());
        } catch (\Throwable $e) {
        }
    }
}
