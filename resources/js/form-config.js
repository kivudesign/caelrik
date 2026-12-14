const NUMBER = /^-?(\d+\.?\d*|\.\d+)$/;

// Compares a field value with a bound (min, max, the start of a range): numbers as
// numbers, anything else as text, which orders ISO dates, times and date-times
// (2026-11-05, 09:30, 2026-11-05T09:30). Returns a negative number, 0 or a positive one.
export function compareValues(value, bound) {
  if (NUMBER.test(value) && NUMBER.test(bound)) {
    return parseFloat(value) - parseFloat(bound);
  }
  const [a, b] = [withSeconds(value), withSeconds(bound)];
  return a < b ? -1 : Number(a > b);
}

// 17:00 and 17:00:00 are the same time: browsers add the seconds when the step is under a
// minute, while bounds are usually written without them.
function withSeconds(text) {
  return String(text).replace(/(^|T)(\d{2}:\d{2})$/, '$1$2:00');
}

// Fills the error summary with one link per invalid field, as {id, message} pairs.
export function renderErrorSummary(summary, errors) {
  const list = summary.querySelector('ul');
  list.replaceChildren(...errors.map(({ id, message }) => {
    const item = document.createElement('li');
    const link = item.appendChild(document.createElement('a'));
    link.href = `#${id}`;
    link.className = 'alert-link';
    link.textContent = message;
    return item;
  }));
  summary.hidden = errors.length === 0;
}
