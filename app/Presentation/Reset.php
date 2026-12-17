<?php

namespace App\Presentation;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class Reset
{
    public static function enabled(): bool
    {
        return app()->environment('demo') && config('presentation.enabled') === true;
    }

    public static function guard(): void
    {
        // Aucune option utilisateur ne peut changer la cible. Vérifier AVANT de toucher à la base ou au disque.
        $base = '/srv/avelis-demo/app';
        $database = 'avelis_demo';
        if (! self::enabled() || realpath(base_path()) !== $base
            || realpath(storage_path()) !== $base.'/storage'
            || config('database.default') !== 'pgsql'
            || strlen((string) config('presentation.password')) < 16
            || ! in_array(config('mail.default'), ['array', 'log'], true)
            || config('session.driver') !== 'file'
            || config('cache.default') !== 'file'
            || config('queue.default') !== 'sync') {
            throw new RuntimeException('Environnement DÉMO isolé requis.');
        }
        foreach (['local' => 'private', 'public' => 'public'] as $disk => $dir) {
            $root = $base.'/storage/app/'.$dir;
            if (config("filesystems.disks.$disk.driver") !== 'local'
                || config("filesystems.disks.$disk.root") !== $root
                || realpath($root) !== $root) {
                throw new RuntimeException('Stockage DÉMO non isolé.');
            }
        }
        if (realpath(storage_path('framework/sessions')) !== $base.'/storage/framework/sessions') {
            throw new RuntimeException('Sessions DÉMO non isolées.');
        }
        $actual = DB::selectOne('select current_database() as db, current_user as role, (select case when rolsuper or rolcreatedb or rolcreaterole then 1 else 0 end from pg_roles where rolname = current_user) as privileged');
        if ($actual->db !== $database || $actual->role !== $database || (int) $actual->privileged !== 0) {
            throw new RuntimeException('Base ou rôle DÉMO incorrect.');
        }
    }

    public static function run(bool $empty = false): void
    {
        self::guard();
        $lock = fopen(storage_path('framework/presentation.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Réinitialisation DÉMO déjà en cours.');
        }
        try {
            if (Artisan::call('migrate:fresh', ['--force' => true]) !== 0) {
                throw new RuntimeException('Reconstruction DÉMO interrompue.');
            }
            foreach (['app/private', 'app/public', 'framework/sessions'] as $dir) {
                if (! File::cleanDirectory(storage_path($dir))) {
                    throw new RuntimeException('Nettoyage DÉMO incomplet.');
                }
            }
            Scenario::load($empty);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
