<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('invite_code', 8)->unique()->nullable()->after('email');
        });

        // Backfill existing users with unique random codes.
        $taken = DB::table('users')->whereNotNull('invite_code')->pluck('invite_code')->all();

        foreach (DB::table('users')->whereNull('invite_code')->pluck('id') as $id) {
            do {
                $code = strtoupper(Str::random(8));
            } while (in_array($code, $taken, true));

            $taken[] = $code;
            DB::table('users')->where('id', $id)->update(['invite_code' => $code]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['invite_code']);
            $table->dropColumn('invite_code');
        });
    }
};
