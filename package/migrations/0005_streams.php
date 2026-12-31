<?php

/**
 * Stations which play a stream of a Tonveil server.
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
        // extend() adds no foreign keys: the package detaches the stations itself.
        $schema->extend(
            Table::name('radio_stations')
                ->integer('server_id', nullable: true)
                ->string('stream_id', 36, nullable: true)
                ->string('stream_name', 100, default: '')
                // Up to when the history of the stream has been read.
                ->integer('history_until', default: 0)
                ->unique('server_id', 'stream_id'),
        );
        $schema->extend(
            Table::name('radio_servers')
                ->boolean('stream_https', true)
                // Pause after the server could not be reached.
                ->integer('retry_at', default: 0),
        );
        $schema->extend(
            Table::name('radio_plays')
                // Id in Tonveil, which can give it again after a new installation.
                ->integer('remote_id', nullable: true)
                ->unique('station_id', 'remote_id', 'started_at'),
        );
    }

    public function down(Schema $schema, Connection $db): void
    {
        $schema->dropColumn('radio_plays', 'remote_id');
        foreach (['stream_https', 'retry_at'] as $column) {
            $schema->dropColumn('radio_servers', $column);
        }
        foreach (['server_id', 'stream_id', 'stream_name', 'history_until'] as $column) {
            $schema->dropColumn('radio_stations', $column);
        }
    }
};
