import assert from 'node:assert/strict';
import { test } from 'node:test';
import { percentCents, percentValue } from '../../resources/js/utils/money.ts';

test('percentual digitado vira o texto que o servidor recebe', () => {
  assert.deepEqual(['2,5', '10', '0,05', '100.00', '', '1,'].map(percentValue), ['2.50', '10.00', '0.05', '100.00', '0.00', '1.00']);
  assert.equal(percentValue('1,234'), '1,234');
});

test('percentual sobre o saldo arredonda uma vez, meio para cima, como no servidor', () => {
  assert.deepEqual([[8001, '2,5'], [10, '5'], [9, '5'], [40000, '33,33'], [999999999999, '100']].map(([base, rate]) => percentCents(Number(base), String(rate))),
    [200, 1, 0, 13332, 999999999999]);
});
