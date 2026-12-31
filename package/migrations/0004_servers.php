<?php

/**
 * Table of the Tonveil servers.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

use Forenkern\Database\Connection;
use Forenkern\Database\Migration;
use Forenkern\Database\Schema;
use Forenkern\Database\Table;

return new class implements Migration {
    public function up(Schema $schema, Connection $db): void
    {
        $schema->create(
            Table::name('radio_servers')
                ->id()
                ->string('name', 100)
                ->string('host', 253)
                ->integer('port')
                ->string('public_host', 253, default: '')
                // Encrypted, longer than the key itself.
                ->text('api_key')
                ->string('trust', 10, default: '')
                ->text('certificate')
                ->text('pending_certificate')
                ->string('version', 30, default: '')
                ->string('role', 20, default: '')
                ->text('permissions')
                ->boolean('all_streams')
                ->text('stream_ids')
                ->boolean('env_key')
                ->integer('checked_at', default: 0)
                ->integer('next_check_at', default: 0)
                ->integer('ok_at', default: 0)
                ->integer('failures', default: 0)
                ->string('error', 20, default: '')
                // Changes with address, key and trust: a check which was under way is dropped.
                ->string('revision', 32)
                ->integer('created_at')
                ->integer('updated_at'),
        );
    }

    public function down(Schema $schema, Connection $db): void
    {
        $schema->drop('radio_servers');
    }
};
