<?php

/**
 * Files on their way into the library of a Tonveil server.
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
            Table::name('radio_uploads')
                ->id()
                ->integer('server_id')
                // No foreign key: a file of a deleted member is still handed over.
                ->integer('user_id', nullable: true)
                // Name of the file in the storage folder.
                ->string('token', 32)
                ->string('name', 255)
                ->integer('size')
                ->string('type', 10)
                // Title whose file is replaced, and its path before that.
                ->string('media_id', 36, default: '')
                ->string('media_path', 500, default: '')
                ->string('state', 10)
                ->string('error', 30, default: '')
                // Title which came out of it, or which has the same audio.
                ->string('found_id', 36, default: '')
                ->boolean('found_removed')
                ->integer('attempts', default: 0)
                // Tonveil may have stored the file although no clear answer came.
                ->boolean('unclear')
                ->integer('run_at', default: 0)
                ->integer('created_at')
                ->integer('updated_at')
                ->unique('token')
                ->index('state', 'run_at')
                ->index('server_id')
                ->index('user_id')
                ->foreign('server_id', 'radio_servers'),
        );
        // A single row: only one run sends files.
        $schema->create(
            Table::name('radio_upload_lock')
                ->id()
                ->string('claim', 32, default: '')
                ->integer('claimed_until', default: 0),
        );
        $db->insert('radio_upload_lock', ['id' => 1]);
    }

    public function down(Schema $schema, Connection $db): void
    {
        $schema->drop('radio_upload_lock');
        $schema->drop('radio_uploads');
    }
};
