import { spawnSync } from 'node:child_process';
import { existsSync, realpathSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');

export function realThrowawayPath(database) {
    if (typeof database !== 'string' || database.trim() === '') {
        throw new Error('Refusing to wipe: sqlite database path is empty');
    }
    const resolved = path.resolve(database);
    const real = realExisting(resolved);
    const prefix = `${realpathSync('/tmp')}${path.sep}`;
    if (!real.startsWith(prefix)) {
        throw new Error(`Refusing to wipe: sqlite database must be under /tmp (resolved ${real})`);
    }
    return real;
}

function realExisting(resolved) {
    if (existsSync(resolved)) {
        return realpathSync(resolved);
    }
    const parts = [];
    let current = resolved;
    while (!existsSync(current)) {
        const next = path.dirname(current);
        if (next === current) {
            throw new Error(`Refusing to wipe: cannot resolve ${resolved}`);
        }
        parts.unshift(path.basename(current));
        current = next;
    }
    return path.join(realpathSync(current), ...parts);
}

export function assertResolvedThrowaway(connection, database) {
    if (connection !== 'sqlite') {
        throw new Error(`Refusing to wipe: connection must be sqlite and the path must be under /tmp (connection=${connection} database=${database})`);
    }
    return realThrowawayPath(database);
}

export function readLaravelDatabase(env = process.env) {
    const result = spawnSync('php', ['artisan', 'tinker', '--execute', "echo json_encode(['connection' => config('database.default'), 'database' => config('database.connections.'.config('database.default').'.database')]);"], {
        cwd: ROOT,
        env,
        encoding: 'utf8',
        timeout: 120000,
    });
    const out = `${result.stdout || ''}\n${result.stderr || ''}`;
    if (result.error) {
        throw new Error(`php artisan tinker failed to start: ${result.error.message}`);
    }
    if (result.status !== 0) {
        throw new Error(`php artisan tinker exited ${result.status}\n${out.slice(-2000)}`);
    }
    const line = out.split('\n').map((row) => row.trim()).filter((row) => row.startsWith('{') && row.endsWith('}')).pop();
    if (!line) {
        throw new Error('Could not read the Laravel database config');
    }
    const parsed = JSON.parse(line);
    if (typeof parsed.connection !== 'string') {
        throw new Error('Laravel database config was not usable');
    }
    const database = parsed.database == null ? '' : parsed.database;
    if (typeof database !== 'string') {
        throw new Error('Laravel database config was not usable');
    }
    return { connection: parsed.connection, database };
}
