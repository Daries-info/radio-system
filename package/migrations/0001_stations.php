<?php

/**
 * Table of the stations.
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
            Table::name('radio_stations')
                ->id()
                ->string('title', 100)
                ->text('description')
                ->string('color', 7)
                ->string('source', 20, default: 'url')
                ->string('url_normal', 250, default: '')
                ->string('url_low', 250, default: '')
                ->string('url_high', 250, default: '')
                ->string('audience', 190, default: 'all')
                ->boolean('active')
                ->integer('sort', default: 0)
                ->integer('created_at')
                ->integer('updated_at')
                ->index('active', 'sort'),
        );
    }

    public function down(Schema $schema, Connection $db): void
    {
        $schema->drop('radio_stations');
    }
};
