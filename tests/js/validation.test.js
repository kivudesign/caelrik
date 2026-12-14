import { MESSAGES, brokenRule, createValidation } from '../../resources/js/validation.js';
import { initForm } from '../../resources/js/form.js';
import { readOptions } from '../../resources/js/core.js';
import { loadFixture } from './helpers.js';

// A form of one field, from its HTML; returns the first input.
function field(html) {
  document.body.innerHTML = `<form id="f" novalidate><div class="mb-3">${html}</div></form>`;
  return document.querySelector('#f input, #f select, #f textarea');
}

const rule = (html, value) => {
  const input = field(html);
  if (value !== undefined) {
    input.value = value;
  }
  return brokenRule({ element: input, inputs: [...input.form.querySelectorAll(`[name="${input.name}"]`)] });
};

describe('rules', () => {
  test('required: text, and empty after trimming', () => {
    expect(rule('<input name="a" required>', '')).toEqual(['required', '']);
    expect(rule('<input name="a" required>', '   ')).toEqual(['required', '']);
    expect(rule('<input name="a" required>', 'x')).toBeNull();
  });

  test('an empty optional field breaks no rule', () => {
    expect(rule('<input type="email" name="a" minlength="3" pattern="[0-9]+">', '')).toBeNull();
  });

  test('e-mail, web address and number', () => {
    expect(rule('<input type="email" name="a">', 'ada')).toEqual(['email', '']);
    expect(rule('<input type="email" name="a">', 'ada@example.com')).toBeNull();
    expect(rule('<input type="url" name="a">', 'example.com')).toEqual(['url', '']);
    expect(rule('<input type="url" name="a">', 'https://example.com/a?b=1')).toBeNull();
    expect(rule('<input type="number" name="a">', '1e3')).toBeNull();
  });

  test('lengths are checked on values set by a script too', () => {
    expect(rule('<input name="a" minlength="8">', 'short')).toEqual(['minLength', 8]);
    expect(rule('<input name="a" maxlength="3">', 'long')).toEqual(['maxLength', 3]);
    expect(rule('<textarea name="a" maxlength="3"></textarea>', 'abc')).toBeNull();
  });

  test('pattern matches the whole value', () => {
    expect(rule('<input name="a" pattern="[0-9]{3}">', '1234')).toEqual(['pattern', '']);
    expect(rule('<input name="a" pattern="[0-9]{3}">', '123')).toBeNull();
    // An invalid pattern checks nothing, as in the browser.
    expect(rule('<input name="a" pattern="([">', 'x')).toBeNull();
  });

  test('min, max and step: numbers as numbers, times and dates as times and dates', () => {
    expect(rule('<input type="number" name="a" min="2" max="10">', '1')).toEqual(['min', '2']);
    expect(rule('<input type="number" name="a" min="2" max="10">', '11')).toEqual(['max', '10']);
    expect(rule('<input type="time" name="a" min="08:00">', '07:59')).toEqual(['min', '08:00']);
    expect(rule('<input type="time" name="a" max="17:00">', '17:00:00')).toBeNull();
    expect(rule('<input type="date" name="a" max="2026-12-31">', '2027-01-01')).toEqual(['max', '2026-12-31']);
    expect(rule('<input type="number" name="a" step="0.5">', '1.5')).toBeNull();
    expect(rule('<input type="number" name="a" step="0.5">', '1.2')).toEqual(['step', '0.5']);
    expect(rule('<input type="number" name="a" min="1" step="2">', '4')).toEqual(['step', '2']);
  });

  test('equal to another field', () => {
    field('<input id="p" name="p"><input id="c" name="c" data-caelrik-equal-to="#p">');
    document.querySelector('#p').value = 'secret';
    const confirmation = document.querySelector('#c');
    confirmation.value = 'other';
    expect(brokenRule({ element: confirmation, inputs: [confirmation] })).toEqual(['equalTo', '']);
    confirmation.value = 'secret';
    expect(brokenRule({ element: confirmation, inputs: [confirmation] })).toBeNull();
  });

  test('a checkbox group needs one box; choices are counted', () => {
    field('<input type="checkbox" name="t[]" value="a" data-caelrik-required="true" data-caelrik-max-choices="1">'
      + '<input type="checkbox" name="t[]" value="b">');
    const boxes = [...document.querySelectorAll('input')];
    const group = { element: boxes[0], inputs: boxes };
    expect(brokenRule(group)).toEqual(['required', '']);
    boxes[1].checked = true;
    expect(brokenRule(group)).toBeNull();
    boxes[0].checked = true;
    expect(brokenRule(group)).toEqual(['maxChoices', 1]);
  });
});

describe('createValidation', () => {
  let form;
  let validation;

  const setUp = (html, options) => {
    document.body.innerHTML = `<form id="f" novalidate>${html}<button type="submit">Send</button></form>`;
    form = document.getElementById('f');
    validation = createValidation(form, options);
  };
  const submit = (submitter) => {
    const event = new SubmitEvent('submit', { bubbles: true, cancelable: true, submitter });
    form.dispatchEvent(event);
    return event;
  };

  afterEach(() => validation.destroy());

  test('a failed submit is stopped, with one message linked to its field', () => {
    setUp('<div class="mb-3"><input id="f-name" name="name" required aria-describedby="f-name-help">'
      + '<div id="f-name-help" class="form-text">Your name.</div></div>');
    const other = jest.fn();
    form.addEventListener('submit', other);

    expect(submit().defaultPrevented).toBe(true);
    expect(other).not.toHaveBeenCalled();
    const input = form.elements.name;
    expect(input.classList.contains('is-invalid')).toBe(true);
    expect(input.getAttribute('aria-invalid')).toBe('true');
    expect(input.getAttribute('aria-describedby')).toBe('f-name-help f-name-feedback');
    const message = document.getElementById('f-name-feedback');
    expect(message.textContent).toBe(MESSAGES.required);
    expect(message.getAttribute('aria-live')).toBe('polite');

    // Fixed: valid, and the message and its link go.
    input.value = 'Ada';
    input.dispatchEvent(new Event('input', { bubbles: true }));
    expect(input.classList.contains('is-valid')).toBe(true);
    expect(input.hasAttribute('aria-invalid')).toBe(false);
    expect(input.getAttribute('aria-describedby')).toBe('f-name-help');
    expect(document.getElementById('f-name-feedback')).toBeNull();
  });

  test('a field is checked as it changes only once it failed', () => {
    setUp('<div class="mb-3"><input id="f-email" type="email" name="email"></div>');
    const input = form.elements.email;
    input.value = 'ada';
    input.dispatchEvent(new Event('input', { bubbles: true }));
    expect(input.classList.contains('is-invalid')).toBe(false);

    validation.validate();
    expect(input.classList.contains('is-invalid')).toBe(true);
    input.value = 'ada@example.com';
    input.dispatchEvent(new Event('input', { bubbles: true }));
    expect(input.classList.contains('is-valid')).toBe(true);
  });

  test('messages: labels() replace the defaults, a field message() replaces all of its own', () => {
    setUp('<div class="mb-3"><input id="f-a" name="a" required minlength="3"></div>'
      + '<div class="mb-3"><input id="f-b" name="b" required data-caelrik-message="Votre nom."></div>', {
      labels: { required: 'Ce champ est obligatoire.', minLength: 'Au moins %s caractères.' },
    });
    validation.validate();
    expect(document.getElementById('f-a-feedback').textContent).toBe('Ce champ est obligatoire.');
    expect(document.getElementById('f-b-feedback').textContent).toBe('Votre nom.');

    form.elements.a.value = 'ab';
    validation.validate();
    expect(document.getElementById('f-a-feedback').textContent).toBe('Au moins 3 caractères.');
  });

  test('a valid submit fires caelrik:valid, which can send the form another way', () => {
    setUp('<div class="mb-3"><input id="f-a" name="a" required value="x"></div>');
    const sent = jest.fn((event) => event.preventDefault());
    form.addEventListener('caelrik:valid', sent);

    expect(submit().defaultPrevented).toBe(true);
    expect(sent).toHaveBeenCalledTimes(1);
    expect(sent.mock.calls[0][0].detail.submit).toBe(true);
  });

  test('a button with formnovalidate sends the form unchecked', () => {
    setUp('<div class="mb-3"><input id="f-a" name="a" required></div>'
      + '<button type="submit" formnovalidate id="draft">Save draft</button>');
    expect(submit(document.getElementById('draft')).defaultPrevented).toBe(false);
    expect(form.elements.a.classList.contains('is-invalid')).toBe(false);
  });

  test('fields without rules, buttons, hidden and disabled inputs are left alone', () => {
    setUp('<input type="hidden" name="h" required><div class="mb-3"><input id="f-n" name="n"></div>'
      + '<div class="mb-3"><input id="f-d" name="d" required disabled></div>'
      + '<div class="mb-3"><input id="f-x" name="x" required data-caelrik-excluded></div>');
    expect(validation.fields()).toHaveLength(0);
    expect(validation.validate()).toBe(true);
    expect(form.querySelector('.is-valid, .is-invalid')).toBeNull();
  });

  test('reset() removes every state and message', () => {
    setUp('<div class="mb-3"><input id="f-a" name="a" required></div>');
    validation.validate();
    validation.reset();
    expect(form.elements.a.classList.contains('is-invalid')).toBe(false);
    expect(form.elements.a.hasAttribute('aria-invalid')).toBe(false);
    expect(form.querySelector('.caelrik-field-error')).toBeNull();
  });
});

describe('Form::labels() reach the browser', () => {
  test('a translated message from PHP', async () => {
    const form = loadFixture('form-labels');
    const validation = await initForm(form, readOptions(form));
    validation.validate();
    expect(form.querySelector('.caelrik-field-error').textContent).toBe('Ce champ est obligatoire.');
    validation.destroy();
  });
});
