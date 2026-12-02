import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { amountFromCents, centsFromAmount, toPrice, toPriceDto } from "../src/model/mappers/priceMapper.js";

describe("prix de l'API (ADR 0002)", () => {
  it("convertit la chaine decimale en centimes sans flottant", () => {
    /** @type {Array<[string, number]>} */
    const cases = [["15.00", 1500], ["15", 1500], ["15.5", 1550], ["0.10", 10], ["0.07", 7], ["1234.99", 123499], ["0.00", 0]];
    for (const [amount, cents] of cases) assert.equal(centsFromAmount(amount), cents, amount);
    // 0.1 + 0.2 en flottant donnerait 30.000000000000004 centimes
    assert.equal(centsFromAmount("0.30"), centsFromAmount("0.10") + centsFromAmount("0.20"));
  });

  it("refuse les montants mal formes (0, pas d'exception)", () => {
    for (const amount of ["1.999", "-1", "abc", "1,50", "", " ", null, undefined, 15, "1e3"]) {
      assert.equal(centsFromAmount(amount), 0, String(amount));
    }
  });

  it("refait la chaine a deux decimales, et l'aller-retour est exact", () => {
    assert.equal(amountFromCents(1500), "15.00");
    assert.equal(amountFromCents(7), "0.07");
    assert.equal(amountFromCents(0), "0.00");
    assert.equal(amountFromCents(-5), "0.00");
    for (const cents of [0, 1, 99, 100, 1550, 123499]) assert.equal(centsFromAmount(amountFromCents(cents)), cents);
    assert.deepEqual(toPrice({ amount: "8.50", currency: "EUR" }), { priceCents: 850, currency: "EUR" });
    assert.deepEqual(toPriceDto(850, "EUR"), { amount: "8.50", currency: "EUR" });
  });
});
