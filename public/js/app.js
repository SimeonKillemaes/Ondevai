// OndeVai – small enhancements only. Every form also works without JavaScript;
// the server always validates the input again.

// Fields made of groups of digits: type only the digits, the separators are added for you.
//   postcode  4450068  → 4450-068    (data-postcode)
//   date      02112026 → 02/11/2026  (data-date-input, day first)
//   time      1800     → 18:00       (data-time-input, 24-hour clock)
// Typing the separator yourself also works and pads with a zero: "2/" → "02/", "9:" → "09:".
// Deleting stays normal: a separator is only added while typing.
function formatDigits(input, groups, separator) {
  input.addEventListener('input', (event) => {
    const total = groups.reduce((sum, size) => sum + size, 0);
    let digits = input.value.replace(/\D/g, '').slice(0, total);

    // The user typed a separator (or another non-digit) in the middle of a group: fill it up with zeros in front
    const typedSeparator = event.inputType === 'insertText' && /\D/.test(event.data ?? '');
    if (typedSeparator) {
      let start = 0;
      for (const size of groups.slice(0, -1)) {
        const inGroup = digits.length - start;
        if (inGroup <= 0) break;
        if (inGroup < size) {
          digits = digits.slice(0, start) + '0'.repeat(size - inGroup) + digits.slice(start);
          break;
        }
        start += size;
      }
    }

    const parts = [];
    let start = 0;
    for (const size of groups) {
      if (start >= digits.length) break;
      parts.push(digits.slice(start, start + size));
      start += size;
    }
    let formatted = parts.join(separator);

    // Just completed a group (not the last one) while typing: add the separator already
    const isTyping = event.inputType === undefined || event.inputType.startsWith('insert');
    const groupEnds = groups.slice(0, -1).map((_, i) => groups.slice(0, i + 1).reduce((a, b) => a + b, 0));
    if (isTyping && groupEnds.includes(digits.length)) {
      formatted += separator;
    }

    if (formatted !== input.value) {
      input.value = formatted;
    }
  });
}

document.querySelectorAll('input[data-postcode]').forEach((input) => formatDigits(input, [4, 3], '-'));
document.querySelectorAll('input[data-date-input]').forEach((input) => formatDigits(input, [2, 2, 4], '/'));
document.querySelectorAll('input[data-time-input]').forEach((input) => formatDigits(input, [2, 2], ':'));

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
