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
