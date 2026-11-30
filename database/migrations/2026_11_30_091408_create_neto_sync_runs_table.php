
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNetoSyncRunsTable extends Migration
{
    public function up()
    {
        Schema::create('neto_sync_runs', function (Blueprint $table) {
            $table->id();

            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();

            $table->string('status', 30)->default('running');

            $table->unsignedInteger('items_received')->default(0);

            $table->unsignedInteger('inserted')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('unchanged')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);

            $table->text('error_message')->nullable();

            $table->timestamps();

            $table->index('status', 'idx_sync_status');
            $table->index('started_at', 'idx_sync_started');
        });
    }

    public function down()
    {
        Schema::dropIfExists('neto_sync_runs');
    }
}
