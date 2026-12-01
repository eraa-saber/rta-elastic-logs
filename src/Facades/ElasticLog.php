<?php

namespace Rta\ElasticLogs\Facades;

use Illuminate\Support\Facades\Facade;
use Rta\ElasticLogs\LogManager;

/**
 * @method static bool write(string|array $store, array $data = [])
 * @method static array search(?string $store, string $query = '', int $size = 50)
 * @method static \Rta\ElasticLogs\DynamicLogStore store(?string $name = null)
 * @method static string defaultStore()
 *
 * @see \Rta\ElasticLogs\LogManager
 */
class ElasticLog extends Facade
{
    protected static function getFacadeAccessor()
    {
        return LogManager::class;
    }
}
