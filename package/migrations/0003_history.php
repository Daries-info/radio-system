<?php

/**
 * Settings of the title history per station.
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
                ->boolean('show_history', true)
                ->integer('history_days', default: 1),
        );
    }

    public function down(Schema $schema, Connection $db): void
    {
        foreach (['show_history', 'history_days'] as $column) {
            $schema->dropColumn('radio_stations', $column);
        }
    }
};
