<?php

/**
 * Tables for titles and listeners of foreign radio servers.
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
        $schema->extend(
            Table::name('radio_stations')
                ->string('status_url', 250, default: '')
                ->string('status_streams', 250, default: '')
                ->boolean('show_listeners'),
        );
        $schema->create(
            Table::name('radio_songs')
                ->id()
                ->string('artist', 190, default: '')
                ->string('title', 190)
                ->string('hash', 32)
                ->integer('created_at')
                ->integer('last_seen_at')
                ->unique('hash')
                ->index('last_seen_at'),
        );
        $schema->create(
            Table::name('radio_status')
                ->integer('station_id')
                ->boolean('online')
                ->integer('song_id', nullable: true)
                ->integer('listeners', nullable: true)
                ->string('claim', 32, default: '')
                ->integer('checked_at', default: 0)
                ->integer('next_check_at', default: 0)
                ->integer('seen_at', default: 0)
                ->integer('failures', default: 0)
                ->string('error', 20, default: '')
                ->primary('station_id')
                ->index('song_id')
                ->foreign('station_id', 'radio_stations')
                ->foreign('song_id', 'radio_songs', 'SET NULL'),
        );
        $schema->create(
            Table::name('radio_plays')
                ->id()
                ->integer('station_id')
                ->integer('song_id')
                ->integer('started_at')
                ->index('station_id', 'started_at')
                ->index('song_id')
                ->index('started_at')
                ->foreign('station_id', 'radio_stations')
                ->foreign('song_id', 'radio_songs', 'RESTRICT'),
        );
        $schema->create(
            Table::name('radio_listeners')
                ->integer('station_id')
                ->integer('hour')
                ->integer('samples')
                ->integer('total')
                ->integer('peak')
                ->primary('station_id', 'hour')
                ->index('hour')
                ->foreign('station_id', 'radio_stations'),
        );
    }

    public function down(Schema $schema, Connection $db): void
    {
        $schema->drop('radio_listeners');
        $schema->drop('radio_plays');
        $schema->drop('radio_status');
        $schema->drop('radio_songs');
        foreach (['status_url', 'status_streams', 'show_listeners'] as $column) {
            $schema->dropColumn('radio_stations', $column);
        }
    }
};
