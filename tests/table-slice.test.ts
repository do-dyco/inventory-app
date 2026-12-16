import { expect, test } from 'vitest';
import { clampPage, slicePage } from '../resources/js/components/data-table';

const assert = {
    equal: (actual: unknown, expected: unknown) =>
        expect(actual).toBe(expected),
    deepEqual: (actual: unknown, expected: unknown) =>
        expect(actual).toEqual(expected),
};

test('clampPage keeps page in range', () => {
    assert.equal(clampPage(0, 5), 1);
    assert.equal(clampPage(3, 5), 3);
    assert.equal(clampPage(99, 5), 5);
    assert.equal(clampPage(5, 0), 1);
});

test('slicePage slices and clamps', () => {
    const rows = [1, 2, 3, 4, 5, 6, 7];
    assert.deepEqual(slicePage(rows, 1, 3), [1, 2, 3]);
    assert.deepEqual(slicePage(rows, 3, 3), [7]);
    assert.deepEqual(slicePage(rows, 99, 3), [7]); // out of range clamps to last
    assert.deepEqual(slicePage([], 1, 25), []);
});
