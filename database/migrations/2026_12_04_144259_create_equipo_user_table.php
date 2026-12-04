<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Los equipos de cada jefe pasan de la columna JSON `users.equipo_ids` a una tabla intermedia
     * con claves foráneas: al eliminar un equipo o un usuario no quedan ids colgando.
     *
     * El `id` autoincremental conserva el orden en que se asignaron (el primero se abre por defecto).
     */
    public function up(): void
    {
        Schema::create('equipo_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('equipo_id');
            $table->foreign('equipo_id')->references('id')->on('equipos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['user_id', 'equipo_id']);
        });

        $equiposExistentes = DB::table('equipos')->pluck('id')->map(fn ($id) => (int) $id)->all();

        DB::table('users')->whereNotNull('equipo_ids')->orderBy('id')->each(function (object $user) use ($equiposExistentes) {
            $filas = collect(json_decode($user->equipo_ids, true) ?? [])
                ->map(fn ($equipoId) => (int) $equipoId)
                ->unique()
                ->filter(fn (int $equipoId) => in_array($equipoId, $equiposExistentes, true))
                ->map(fn (int $equipoId) => ['equipo_id' => $equipoId, 'user_id' => $user->id])
                ->values()
                ->all();

            DB::table('equipo_user')->insert($filas);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('equipo_ids');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('equipo_ids')->nullable()->after('rol');
        });

        DB::table('equipo_user')->orderBy('id')->get()->groupBy('user_id')->each(function ($filas, $userId) {
            DB::table('users')->where('id', $userId)->update([
                'equipo_ids' => json_encode($filas->pluck('equipo_id')->map(fn ($id) => (int) $id)->values()->all()),
            ]);
        });

        Schema::dropIfExists('equipo_user');
    }
};
