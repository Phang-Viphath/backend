<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('integrations')) {
            return;
        }

        Schema::table('integrations', function (Blueprint $table) {
            if (!Schema::hasColumn('integrations', 'bakong_merchant_id')) {
                $table->string('bakong_merchant_id', 150)->nullable()->after('bakong_merchant_name');
            }
            if (!Schema::hasColumn('integrations', 'bakong_api_key')) {
                $table->text('bakong_api_key')->nullable()->after('bakong_merchant_id');
            }
            if (!Schema::hasColumn('integrations', 'bakong_api_base_url')) {
                $table->string('bakong_api_base_url', 255)->nullable()->after('bakong_api_key');
            }
            if (!Schema::hasColumn('integrations', 'bakong_receiver_name')) {
                $table->string('bakong_receiver_name', 150)->nullable()->after('bakong_api_base_url');
            }
            if (!Schema::hasColumn('integrations', 'bakong_receiver_city')) {
                $table->string('bakong_receiver_city', 100)->nullable()->after('bakong_receiver_name');
            }
            if (!Schema::hasColumn('integrations', 'bakong_currency')) {
                $table->string('bakong_currency', 10)->default('USD')->after('bakong_receiver_city');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('integrations')) {
            return;
        }

        Schema::table('integrations', function (Blueprint $table) {
            $cols = [
                'bakong_merchant_id',
                'bakong_api_key',
                'bakong_api_base_url',
                'bakong_receiver_name',
                'bakong_receiver_city',
                'bakong_currency',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('integrations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
