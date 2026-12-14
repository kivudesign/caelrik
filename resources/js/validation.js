// Form validation in the browser (Form): the rules PHP writes on the fields, checked before
// the form is sent, with Bootstrap's look. It is a convenience for the user only: anyone can
// change the page or send the request without it, so the server checks every value again.
//
// The rules are read from the fields: the HTML attributes (required, minlength, maxlength,
// min, max, step, pattern, type email, url and number) and Caelrik's own (data-caelrik-*):
// equal to another field, on or after a date range's start, the number of choices, a
// key-value list's keys and a signature. Each is checked here, not by the browser, which
// skips some for values set by a script; the browser only says when a date or a number is
// incomplete.
//
// An invalid field gets is-invalid, aria-invalid and one message under it, linked with
// aria-describedby; a valid one gets is-valid. A field checked and found invalid is checked
// again as the user changes it. A failed submit is stopped, and the form fires
// caelrik:invalid; a valid one fires caelrik:valid, which can be cancelled to send the form
// another way.
import { compareValues } from './form-config.js';
import { keyInputProblem } from './form-key-value.js';

// The default messages; Form::labels() replaces them, and a field's message() replaces all
// of its own. %s is the rule's value: a length, a bound, a number of choices.
export const MESSAGES = {
  required: 'This field is required.',
  email: 'Enter an e-mail address, such as name@example.com.',
  url: 'Enter a web address, such as https://example.com.',
  number: 'Enter a number.',
  invalid: 'Enter a complete, valid value.',
  minLength: 'Enter at least %s characters.',
  maxLength: 'Enter at most %s characters.',
  min: 'Enter %s or more.',
  max: 'Enter %s or less.',
  step: 'Enter a value in steps of %s.',
  pattern: 'Enter a value in the format asked for.',
  equalTo: 'This does not match.',
  minChoices: 'Choose at least %s.',
  maxChoices: 'Choose at most %s.',
  after: 'This must be on or after the start.',
  keyNeeded: 'Enter a key for this value.',
  keyUnique: 'This key is already used.',
  signature: 'Draw or type your signature.',
};

// The HTML specification's e-mail address: what a browser accepts in type="email".
const EMAIL = /^[a-zA-Z0-9.!#$%&'*+/=?^_`{|}~-]+@[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*$/;
const NUMBER = /^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i;
const BOUNDED = ['number', 'date', 'time', 'datetime-local', 'month', 'week'];

// Not fields: buttons, hidden inputs, the search box of a searchable select (the hidden
// select is the field), and inputs replaced by a library that checks them itself.
const EXCLUDED = 'input[type=button], input[type=submit], input[type=reset], input[type=image], input[type=hidden], '
  + '.ts-wrapper input, .ts-dropdown input, .ql-container input, [data-caelrik-excluded]';

// What a field submits: the checked values of a group, the selected options, or the text.
function valuesOf(field) {
  const { element, inputs } = field;
  if (element.type === 'checkbox' || element.type === 'radio') {
    return inputs.filter((input) => input.checked).map((input) => input.value);
  }
  if (element instanceof HTMLSelectElement && element.multiple) {
    return [...element.selectedOptions].map((option) => option.value);
  }
  return null;
}

const attribute = (element, name) => element.getAttribute(name);
const hasRule = (element, name) => element.hasAttribute(name);

function signatureGiven(input) {
  const fieldset = input.closest('fieldset[data-caelrik-signature]');
  return Boolean(fieldset?.querySelector('.caelrik-signature-value')?.value);
}

// The first rule a field breaks, as [rule, value for the message], or null.
export function brokenRule(field) {
  const { element } = field;
  const list = valuesOf(field);
  const text = list === null ? element.value : '';
  const empty = list === null ? text.trim() === '' : list.length === 0;

  // Rules checked even when the field is empty.
  if (element.validity?.badInput) {
    return [element.type === 'number' ? 'number' : 'invalid', ''];
  }
  if (empty && (element.required || attribute(element, 'data-caelrik-required') === 'true')) {
    return ['required', ''];
  }
  if (hasRule(element, 'data-caelrik-signature-required') && !signatureGiven(element)) {
    return ['signature', ''];
  }
  // A key-value list's key: a value needs a key, and a key is used once.
  const keyProblem = element.closest('.caelrik-key-value-row') ? keyInputProblem(element) : null;
  if (keyProblem === 'missing' && hasRule(element, 'data-caelrik-key-needed')) {
    return ['keyNeeded', ''];
  }
  if (keyProblem === 'duplicate' && hasRule(element, 'data-caelrik-key-unique')) {
    return ['keyUnique', ''];
  }
  if (empty) {
    return null;
  }

  if (list !== null) {
    const fewest = Number(attribute(element, 'data-caelrik-min-choices'));
    const most = Number(attribute(element, 'data-caelrik-max-choices'));
    if (fewest > 0 && list.length < fewest) {
      return ['minChoices', fewest];
    }
    if (most > 0 && list.length > most) {
      return ['maxChoices', most];
    }
    return null;
  }

  if (element.type === 'email' && !EMAIL.test(text)) {
    return ['email', ''];
  }
  if (element.type === 'url' && !isUrl(text)) {
    return ['url', ''];
  }
  if (element.type === 'number' && !NUMBER.test(text)) {
    return ['number', ''];
  }
  const shortest = Number(attribute(element, 'minlength'));
  const longest = Number(attribute(element, 'maxlength'));
  if (shortest > 0 && text.length < shortest) {
    return ['minLength', shortest];
  }
  if (hasRule(element, 'maxlength') && longest >= 0 && text.length > longest) {
    return ['maxLength', longest];
  }
  const pattern = attribute(element, 'pattern');
  if (pattern && !matches(pattern, text)) {
    return ['pattern', ''];
  }
  // A date range's end: on or after its start. Before min, which follows the start: one
  // message, the one that says why.
  const start = hasRule(element, 'data-caelrik-after')
    ? element.form?.querySelector(attribute(element, 'data-caelrik-after'))
    : null;
  if (start && start.value !== '' && compareValues(text, start.value) < 0) {
    return ['after', ''];
  }
  if (BOUNDED.includes(element.type)) {
    const min = attribute(element, 'min');
    const max = attribute(element, 'max');
    if (min && compareValues(text, min) < 0) {
      return ['min', min];
    }
    if (max && compareValues(text, max) > 0) {
      return ['max', max];
    }
  }
  const step = attribute(element, 'step');
  if (element.type === 'number' && step && step !== 'any' && !inStep(text, step, attribute(element, 'min'))) {
    return ['step', step];
  }
  const other = hasRule(element, 'data-caelrik-equal-to')
    ? element.form?.querySelector(attribute(element, 'data-caelrik-equal-to'))
    : null;
  if (other && text !== other.value) {
    return ['equalTo', ''];
  }
  return null;
}

function isUrl(text) {
  try {
    return Boolean(new URL(text).protocol);
  } catch {
    return false;
  }
}

// The whole value matches, as the browser checks pattern; an invalid pattern checks nothing.
function matches(pattern, text) {
  for (const flags of ['v', 'u']) {
    try {
      return new RegExp(`^(?:${pattern})$`, flags).test(text);
    } catch {
      // Try the next flags: older browsers have no "v".
    }
  }
  return true;
}

function inStep(text, step, min) {
  const size = Number(step);
  if (!(size > 0)) {
    return true;
  }
  const base = NUMBER.test(min ?? '') ? Number(min) : 0;
  const steps = (Number(text) - base) / size;
  return Math.abs(steps - Math.round(steps)) < 1e-9;
}

// Does the field have a rule at all? Fields without one are left alone.
function hasRules(field) {
  const { element } = field;
  return element.required
    || ['data-caelrik-required', 'data-caelrik-signature-required', 'data-caelrik-key-needed',
      'data-caelrik-key-unique', 'data-caelrik-min-choices', 'data-caelrik-max-choices', 'data-caelrik-after',
      'data-caelrik-equal-to', 'minlength', 'maxlength', 'pattern', 'min', 'max', 'step'].some((name) => hasRule(element, name))
    || ['email', 'url', 'number', 'date', 'time', 'datetime-local', 'month', 'week'].includes(element.type);
}

// The form's fields, in order: a radio or checkbox group is one field, named by its first
// input. Read again each time: repeater and key-value rows come and go.
export function fieldsOf(container, form = container) {
  const fields = [];
  const groups = new Map();
  for (const input of container.querySelectorAll('input, select, textarea')) {
    if (input.disabled || input.matches(EXCLUDED) || (input.form ?? form) !== form) {
      continue;
    }
    if ((input.type === 'radio' || input.type === 'checkbox') && input.name) {
      const group = groups.get(input.name);
      if (group) {
        group.inputs.push(input);
        continue;
      }
      const field = { element: input, inputs: [input] };
      groups.set(input.name, field);
      fields.push(field);
      continue;
    }
    fields.push({ element: input, inputs: [input] });
  }
  // A group's other inputs outside the container (a group is never split, but be sure).
  for (const field of groups.values()) {
    if (container !== form) {
      field.inputs = [...form.querySelectorAll('input')].filter(
        (input) => input.name === field.element.name && input.type === field.element.type,
      );
    }
  }
  return fields.filter(hasRules);
}

// The elements that show a field's state: its inputs, and the visible box of a searchable
// select (Tom Select hides the select).
function stateElements(field) {
  const box = field.element.tomselect?.wrapper;
  return box ? [...field.inputs, box] : field.inputs;
}

// The elements assistive technology reads: the inputs, or a searchable select's search box.
function readElements(field) {
  const search = field.element.tomselect?.control_input;
  return search ? [...field.inputs, search] : field.inputs;
}

function describe(element, id, add) {
  const ids = (element.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((each) => each && each !== id);
  if (add) {
    ids.push(id);
  }
  if (ids.length > 0) {
    element.setAttribute('aria-describedby', ids.join(' '));
  } else {
    element.removeAttribute('aria-describedby');
  }
}

let counter = 0;

function feedbackId(element) {
  if (!element.id) {
    counter += 1;
    element.id = `caelrik-field-${counter}`;
  }
  return `${element.id}-feedback`;
}

export function createValidation(form, { labels = {}, liveRegions = true } = {}) {
  const messages = { ...MESSAGES, ...labels };
  // Fields checked and found invalid once: checked again as they change.
  const watched = new WeakSet();
  const results = new WeakMap();
  const feedbacks = new WeakMap();

  const messageFor = (element, [rule, value]) => {
    const own = attribute(element, 'data-caelrik-message')
      ?? attribute(element, `data-caelrik-${rule.replace(/[A-Z]/g, (letter) => `-${letter.toLowerCase()}`)}-message`);
    return own ?? String(messages[rule] ?? MESSAGES[rule]).replaceAll('%s', String(value));
  };

  // Shows a field's state: null for valid, or its message.
  const show = (field, message) => {
    const { element } = field;
    for (const each of stateElements(field)) {
      each.classList.toggle('is-invalid', message !== null);
      each.classList.toggle('is-valid', message === null);
    }
    // The server's message is replaced by the browser's check.
    const group = element.closest('.mb-3');
    const server = group?.querySelector('.caelrik-server-error');
    if (server) {
      for (const each of group.querySelectorAll('[aria-describedby]')) {
        describe(each, server.id, false);
      }
      server.remove();
    }

    const id = feedbackId(element);
    let feedback = feedbacks.get(element);
    if (message === null) {
      feedback?.remove();
      feedbacks.delete(element);
    } else {
      if (!feedback?.isConnected) {
        feedback = document.createElement('div');
        feedback.id = id;
        feedback.className = 'invalid-feedback d-block caelrik-field-error';
        if (liveRegions) {
          feedback.setAttribute('aria-live', 'polite');
        }
        const container = element.closest('.caelrik-key-value-row, .mb-3') ?? element.parentElement;
        container.append(feedback);
        feedbacks.set(element, feedback);
      }
      feedback.textContent = message;
    }
    for (const each of readElements(field)) {
      describe(each, id, message !== null);
      if (message === null) {
        each.removeAttribute('aria-invalid');
      } else {
        each.setAttribute('aria-invalid', 'true');
      }
    }
  };

  // Checks fields and shows their state; returns those that are invalid, with their message.
  const check = (fields) => fields.filter((field) => {
    const broken = brokenRule(field);
    const message = broken ? messageFor(field.element, broken) : null;
    field.message = message;
    results.set(field.element, message);
    if (message !== null) {
      watched.add(field.element);
    }
    show(field, message);
    return message !== null;
  });

  const fieldOf = (input) => fieldsOf(form).find((field) => field.inputs.includes(input) || field.element === input);

  const api = {
    // The fields with rules, as {element, inputs, message}.
    fields: () => fieldsOf(form),
    // The fields of a part of the form (a wizard step, a repeater row).
    fieldsIn: (container) => fieldsOf(container, form),
    // Checks these fields, without the form's events; returns the invalid ones.
    check,
    // Checks one field, given by any of its inputs; true when it is valid.
    validateField(input) {
      const field = fieldOf(input);
      return field ? check([field]).length === 0 : true;
    },
    // Checks the whole form and fires caelrik:invalid or caelrik:valid; true when valid.
    validate({ submit = false } = {}) {
      const invalid = check(fieldsOf(form));
      if (invalid.length > 0) {
        form.dispatchEvent(new CustomEvent('caelrik:invalid', { bubbles: true, detail: { fields: invalid, submit } }));
        return false;
      }
      return form.dispatchEvent(new CustomEvent('caelrik:valid', { bubbles: true, cancelable: true, detail: { submit } }));
    },
    // The message a field showed at its last check (null: valid, undefined: not checked).
    messageOf: (input) => results.get(fieldOf(input)?.element ?? input),
    // Removes every state and message the checks added.
    reset() {
      for (const field of fieldsOf(form)) {
        watched.delete(field.element);
        results.delete(field.element);
        for (const each of stateElements(field)) {
          each.classList.remove('is-invalid', 'is-valid');
        }
        const id = feedbackId(field.element);
        feedbacks.get(field.element)?.remove();
        feedbacks.delete(field.element);
        for (const each of readElements(field)) {
          describe(each, id, false);
          each.removeAttribute('aria-invalid');
        }
      }
    },
    destroy() {
      form.removeEventListener('submit', onSubmit);
      form.removeEventListener('input', onChange);
      form.removeEventListener('change', onChange);
      api.reset();
      delete form.caelrikValidation;
    },
  };

  // A failed submit is stopped before any other listener; a button with formnovalidate
  // sends the form unchecked, as without JavaScript.
  function onSubmit(event) {
    if (event.submitter?.formNoValidate) {
      return;
    }
    if (!api.validate({ submit: true })) {
      event.preventDefault();
      event.stopImmediatePropagation();
    }
  }

  // A field that failed is checked again as the user changes it.
  function onChange(event) {
    const field = fieldOf(event.target);
    if (field && watched.has(field.element)) {
      check([field]);
    }
  }

  form.addEventListener('submit', onSubmit);
  form.addEventListener('input', onChange);
  form.addEventListener('change', onChange);
  form.caelrikValidation = api;
  return api;
}
