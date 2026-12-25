import test from 'node:test';
import assert from 'node:assert/strict';
import { validateTask } from '../inspect.mjs';

test('accepts a bounded same-host page set', () => {
  assert.equal(validateTask({ pages: [{ url: 'https://example.com/', html: '<h1>Home</h1>' }, { url: 'https://example.com/contact', html: '<h1>Contact</h1>' }] }).pages.length, 2);
});

test('rejects external, local-port, and duplicate navigation', () => {
  for (const pages of [
    [{ url: 'https://example.com/', html: '' }, { url: 'http://169.254.169.254/', html: '' }],
    [{ url: 'http://example.com:8080/', html: '' }],
    [{ url: 'https://example.com/', html: '' }, { url: 'https://example.com/', html: '' }],
  ]) assert.throws(() => validateTask({ pages }));
});

test('rejects oversized or missing page input', () => {
  assert.throws(() => validateTask({ pages: [] }));
  assert.throws(() => validateTask({ pages: [{ url: 'https://example.com/', html: 'x'.repeat(500_001) }] }));
});
