document.addEventListener('DOMContentLoaded', () => {
    const fieldset = document.querySelector('.invoice-items');
    if (!fieldset) return;
    const list = fieldset.querySelector('[data-invoice-lines]');
    const template = fieldset.querySelector('[data-invoice-template]');
    const add = fieldset.querySelector('[data-add-line]');
    const max = 9999999999n;
    function asCents(text) {
        if (!/^\d{1,8}(?:\.\d{1,2})?$/.test(text)) return null;
        const [units, cents=''] = text.split('.');
        return BigInt(units)*100n + BigInt(cents.padEnd(2, '0'));
    }
    const decimal = cents => (cents/100n) + '.' + String(cents%100n).padStart(2, '0') + ' ₪';
    function refresh() {
        const lines = [...list.querySelectorAll('.invoice-line')];
        let total = 0n, valid = true;
        for (const line of lines) {
            const q = line.querySelector('[name="service_quantity[]"]').value;
            const price = asCents(line.querySelector('[name="service_unit_price[]"]').value);
            const quantity = /^[1-9]\d{0,9}$/.test(q) ? BigInt(q) : null;
            const amount = quantity === null || quantity > 2147483647n || price === null ? null : quantity*price;
            line.querySelector('[data-line-total]').textContent = amount === null || amount > max ? '—' : decimal(amount);
            line.querySelector('[data-remove-line]').disabled = lines.length === 1;
            if (amount === null || amount > max) valid=false; else total += amount;
        }
        fieldset.querySelector('[data-invoice-total]').textContent = valid && total<=max ? decimal(total) : '—';
        add.disabled = lines.length >= 50;
    }
    add.addEventListener('click', () => {
        if (list.children.length >= 50) return;
        list.appendChild(template.content.cloneNode(true));
        list.lastElementChild.querySelector('input').focus();
        refresh();
    });
    list.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-line]');
        if (button && list.children.length > 1) { button.closest('.invoice-line').remove(); refresh(); }
    });
    list.addEventListener('input', refresh);
    refresh();
});
