<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Log;

use Monolog\Formatter\LineFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Logger as MonologLogger;

class Logger
{
    private static ?MonologLogger $instance = null;

    public static function getInstance(): MonologLogger
    {
        if (self::$instance === null) {
            self::$instance = self::build();
        }
        return self::$instance;
    }

    private static function build(): MonologLogger
    {
        $logDir = defined('LOG_PATH') && LOG_PATH !== ''
            ? LOG_PATH
            : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';

        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        $levelMap = [
            'debug'     => MonologLogger::DEBUG,
            'info'      => MonologLogger::INFO,
            'notice'    => MonologLogger::NOTICE,
            'warning'   => MonologLogger::WARNING,
            'error'     => MonologLogger::ERROR,
            'critical'  => MonologLogger::CRITICAL,
            'alert'     => MonologLogger::ALERT,
            'emergency' => MonologLogger::EMERGENCY,
        ];

        $levelName = defined('LOG_LEVEL') ? strtolower(LOG_LEVEL) : 'debug';
        $level     = $levelMap[$levelName] ?? MonologLogger::DEBUG;

        $logFile  = $logDir . DIRECTORY_SEPARATOR . 'crm-' . date('Y-m-d') . '.log';
        $handler  = new StreamHandler($logFile, $level);

        $formatter = new LineFormatter(
            "[%datetime%] %channel%.%level_name%: %message% %context%\n",
            'Y-m-d H:i:s',
            allowInlineLineBreaks: true,
            ignoreEmptyContextAndExtra: true
        );
        $handler->setFormatter($formatter);

        $logger = new MonologLogger('crm');
        $logger->pushHandler($handler);

        return $logger;
    }
}
