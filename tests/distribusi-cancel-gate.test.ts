/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { expect, test } from 'vitest';

// Guard: the superadmin-only cancel action on the distribution detail
// page must be gated by is_superadmin (server route is role:superadmin).
const source = readFileSync(
    'resources/js/pages/gudang/distribusi-show.tsx',
    'utf8',
);

test('cancel button is hidden for non-superadmin users', () => {
    expect(source).toMatch(/const canCancel =\s*\n?\s*isSuperadmin &&/);
});
