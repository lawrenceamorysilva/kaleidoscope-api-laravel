
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNetoProductAuditsTable extends Migration
{
    public function up()
    {
        Schema::create('neto_product_audits', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('neto_product_id')->nullable();
            $table->unsignedBigInteger('neto_id')->nullable();

            $table->string('sku', 255);
            $table->string('field', 100);

            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();

            $table->string('event_type', 50)->default('updated');

            $table->unsignedBigInteger('sync_run_id')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index('sku', 'idx_audit_sku');
            $table->index('field', 'idx_audit_field');
            $table->index('event_type', 'idx_audit_event');
            $table->index('created_at', 'idx_audit_created');
            $table->index('sync_run_id', 'idx_audit_sync_run');
        });
    }

    public function down()
    {
        Schema::dropIfExists('neto_product_audits');
    }
}
