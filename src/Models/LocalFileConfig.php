<?php

namespace DreamFactory\Core\File\Models;

use DreamFactory\Core\Exceptions\BadRequestException;
use DreamFactory\Core\File\Components\LocalPathRules;
use DreamFactory\Core\File\Services\LocalFileService;

class LocalFileConfig extends FilePublicPath
{
    /**
     * {@inheritdoc}
     */
    public static function setConfig($id, $config, $local_config = null)
    {
        static::checkRootFolder($config);

        return parent::setConfig($id, $config, $local_config);
    }

    /**
     * {@inheritdoc}
     */
    public static function storeConfig($id, $config)
    {
        static::checkRootFolder($config);

        return parent::storeConfig($id, $config);
    }

    /**
     * Check the root folder when the service is saved. Relative folders are checked as the
     * folder they name under the storage folder; folders that use lookups are checked when
     * the service starts.
     *
     * @throws BadRequestException
     */
    protected static function checkRootFolder($config): void
    {
        $root = is_array($config) ? ($config['container'] ?? null) : null;
        if (!is_string($root) || '' === trim($root) || str_contains($root, '{')) {
            return;
        }
        $path = LocalFileService::rootFolderPath($root);
        LocalPathRules::checkRootFolderAvailable($path);
        if (null !== $reason = LocalPathRules::rootFolderRestriction($path)) {
            throw new BadRequestException($reason);
        }
    }

    /**
     * @param array $schema
     */
    protected static function prepareConfigSchemaField(array &$schema)
    {
        switch ($schema['name']) {
            case 'container':
                $schema['label'] = 'Root Folder';
                $schema['description'] = 'Enter a full folder path from your system root, ' .
                    'or a path relative to the configured storage folder for this installation, i.e. ' . storage_path() .
                    '. This path must be readable and writable by the web server.';
                break;
            default:
                parent::prepareConfigSchemaField($schema);
                break;
        }
    }
}