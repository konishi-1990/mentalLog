<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * 外部連携用の API キー（ユーザ毎・自動生成）。
     * 既存ユーザにもここでキーを入れてから NOT NULL にする。
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('api_key', 64)->nullable()->after('password');
        });

        // モデル（User::generateApiKey）に依存させず、マイグレーション単体で完結させる
        DB::table('users')->whereNull('api_key')->orderBy('id')->each(function (object $user) {
            DB::table('users')->where('id', $user->id)->update([
                'api_key' => 'ml_'.Str::random(48),
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('api_key', 64)->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['api_key']);
            $table->dropColumn('api_key');
        });
    }
};
