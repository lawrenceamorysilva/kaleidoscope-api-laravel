
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('neto_sync_runs', function (Blueprint $table) {
            $table->unsignedInteger('dso_items_received')->nullable();
            $table->unsignedInteger('dso_inserted')->nullable();
            $table->unsignedInteger('dso_updated')->nullable();
            $table->unsignedInteger('dso_unchanged')->nullable();
            $table->unsignedInteger('dso_skipped')->nullable();
            $table->unsignedInteger('dso_failed')->nullable();
        });
    }

    public function down()
    {
        Schema::table('neto_sync_runs', function (Blueprint $table) {
            $table->dropColumn([
                'dso_items_received',
                'dso_inserted',
                'dso_updated',
                'dso_unchanged',
                'dso_skipped',
                'dso_failed',
            ]);
        });
    }
};
