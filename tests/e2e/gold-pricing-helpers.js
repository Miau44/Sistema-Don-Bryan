export async function setManualQuote(form, {ounce = '31.1035', exchangeRate, discount = '0'}) {
    await form.locator('[data-gold-quote-input="ounce"]').fill(String(ounce).replace('.', ','));
    await form.locator('[data-gold-quote-input="rate"]').fill(String(exchangeRate).replace('.', ','));
    await form.locator('[data-gold-quote-input="discount"]').fill(String(discount).replace('.', ','));
}

export async function setQuoteForUnitPrice(form, price, purity) {
    const exchangeRate = (Number(price) * 100 / Number(purity)).toFixed(6);
    await setManualQuote(form, {exchangeRate});
}
