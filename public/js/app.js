// OndeVai – small enhancements only. Every form also works without JavaScript;
// the server always validates the input again.

// Postcode fields (data-postcode): type the digits, the "-" after the first 4 is added for you.
// 4450068 → 4450-068. Deleting stays normal: the dash is only added while typing.
document.querySelectorAll('input[data-postcode]').forEach((input) => {
  input.addEventListener('input', (event) => {
    const digits = input.value.replace(/\D/g, '').slice(0, 7);
    let formatted = digits.length > 4 ? `${digits.slice(0, 4)}-${digits.slice(4)}` : digits;

    const isTyping = event.inputType === undefined || event.inputType.startsWith('insert');
    if (digits.length === 4 && isTyping) {
      formatted += '-';
    }

    if (formatted !== input.value) {
      input.value = formatted;
    }
  });
});

// New request: add and remove item rows, and show the brand rule only when a brand is filled in.
// Without JavaScript the form shows one row with the rule always visible; the server ignores
// the rule when there is no brand.
const itemList = document.querySelector('[data-item-list]');
if (itemList) {
  const MAX_ITEMS = 30;
  const template = document.querySelector('[data-item-template]');
  const addButton = document.querySelector('[data-add-item]');
  // new rows get numbers that were never used, so field names stay unique
  let nextIndex = itemList.querySelectorAll('[data-item-row]').length;

  const rows = () => itemList.querySelectorAll('[data-item-row]');

  const showRuleOnlyWithBrand = (row) => {
    const brand = row.querySelector('[data-brand-input]');
    row.querySelector('[data-rule-field]').hidden = brand.value.trim() === '';
  };

  // Renumber "Item 1, Item 2…", hide Remove when only one row is left, hide Add at the maximum
  const refresh = () => {
    const all = rows();
    all.forEach((row, i) => {
      row.querySelector('[data-item-number]').textContent = String(i + 1);
      const remove = row.querySelector('[data-remove-item]');
      remove.hidden = all.length === 1;
      remove.setAttribute('aria-label', `Remove item ${i + 1}`);
    });
    addButton.hidden = all.length >= MAX_ITEMS;
  };

  const setUpRow = (row) => {
    showRuleOnlyWithBrand(row);
    row.querySelector('[data-brand-input]').addEventListener('input', () => showRuleOnlyWithBrand(row));
    row.querySelector('[data-remove-item]').addEventListener('click', () => {
      row.remove();
      refresh();
      addButton.focus(); // keep keyboard users in a sensible place
    });
  };

  addButton.addEventListener('click', () => {
    const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex));
    nextIndex += 1;
    itemList.insertAdjacentHTML('beforeend', html);
    const row = itemList.lastElementChild;
    setUpRow(row);
    refresh();
    row.querySelector('input').focus();
  });

  rows().forEach(setUpRow);
  refresh();
}
