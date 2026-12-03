import assert from 'node:assert/strict';
import { existsSync, readFileSync, realpathSync, symlinkSync, unlinkSync } from 'node:fs';
import path from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { assertResolvedThrowaway, readLaravelDatabase } from './throwaway-db.mjs';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const TMP = `${realpathSync('/tmp')}${path.sep}`;

test('a path that climbs out of /tmp is refused', () => {
    assert.throws(() => assertResolvedThrowaway('sqlite', '/tmp/../etc/passwd'), /under \/tmp/);
    assert.throws(() => assertResolvedThrowaway('sqlite', '/tmp/foo/../../etc/passwd'), /under \/tmp/);
    assert.throws(() => assertResolvedThrowaway('mysql', '/tmp/olym.sqlite'), /connection=mysql/);
});

test('a sqlite file under /tmp is accepted, including one that does not exist yet', () => {
    const database = path.join('/tmp', `olym-clips-${process.pid}-missing.sqlite`);
    const real = assertResolvedThrowaway('sqlite', database);
    assert.equal(real.startsWith(TMP), true);
    assert.equal(existsSync(database), false);
});

test('a symlink under /tmp that points outside /tmp is refused', () => {
    const link = path.join('/tmp', `olym-clips-${process.pid}-link.sqlite`);
    if (existsSync(link)) {
        unlinkSync(link);
    }
    symlinkSync('/etc/passwd', link);
    try {
        assert.throws(() => assertResolvedThrowaway('sqlite', link), /under \/tmp/);
    } finally {
        unlinkSync(link);
    }
});

test('the guard reads the database Laravel resolves, not a node env that disagrees with the config cache', () => {
    const cache = path.join(ROOT, 'bootstrap/cache/config.php');
    const injected = { ...process.env, DB_CONNECTION: 'sqlite', DB_DATABASE: '/tmp/../etc/olym-clips-escape.sqlite' };
    const seen = readLaravelDatabase(injected);
    if (existsSync(cache)) {
        assert.notEqual(seen.database, injected.DB_DATABASE);
        return;
    }
    assert.equal(seen.connection, 'sqlite');
    assert.equal(seen.database, injected.DB_DATABASE);
    assert.throws(() => assertResolvedThrowaway(seen.connection, seen.database), /under \/tmp/);
});

test('the recorder takes the simulator password from TournamentScenario', () => {
    const text = readFileSync(fileURLToPath(new URL('./record.mjs', import.meta.url)), 'utf8');
    assert.equal(text.includes('simulation-pass-1'), false);
    assert.equal(text.includes('TournamentScenario::PASSWORD'), true);
});
