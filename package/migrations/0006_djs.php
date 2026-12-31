<?php

/**
 * DJ accounts on the Tonveil servers, and who is on air.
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
            Table::name('radio_djs')
                ->id()
                ->integer('server_id')
                // No foreign key: without a member the account still has to be deleted on the server.
                ->integer('user_id', nullable: true)
                // Id in Tonveil, null until the account exists.
                ->string('dj_id', 36, nullable: true)
                ->string('username', 64, default: '')
                // Display name under which the account is created, to find it again after an unclear outcome.
                ->string('token', 40)
                // Server address the row is meant for.
                ->string('address', 300)
                ->integer('claimed_at', default: 0)
                ->integer('password_set_at', default: 0)
                ->string('sync_error', 20, default: '')
                ->integer('created_at')
                ->integer('updated_at')
                ->unique('server_id', 'user_id')
                ->unique('server_id', 'dj_id')
                ->index('user_id')
                ->foreign('server_id', 'radio_servers'),
        );
        $schema->create(
            Table::name('radio_dj_stations')
                ->integer('account_id')
                ->integer('station_id')
                ->primary('account_id', 'station_id')
                ->index('station_id')
                ->foreign('account_id', 'radio_djs')
                ->foreign('station_id', 'radio_stations'),
        );
        $schema->extend(
            Table::name('radio_servers')
                // Only one run compares the accounts of a server.
                ->string('dj_claim', 32, default: '')
                ->integer('dj_sync_until', default: 0),
        );
        $schema->extend(Table::name('radio_stations')->integer('dj_port', default: 0));
        $schema->extend(
            Table::name('radio_status')
                ->string('dj_id', 36, default: '')
                ->string('dj_name', 100, default: ''),
        );
    }

    public function down(Schema $schema, Connection $db): void
    {
        $schema->drop('radio_dj_stations');
        $schema->drop('radio_djs');
        foreach (['dj_claim', 'dj_sync_until'] as $column) {
            $schema->dropColumn('radio_servers', $column);
        }
        $schema->dropColumn('radio_stations', 'dj_port');
        foreach (['dj_id', 'dj_name'] as $column) {
            $schema->dropColumn('radio_status', $column);
        }
    }
};
