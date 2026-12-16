import { compareValues, renderErrorSummary } from './form-config.js';
import { createValidation } from './validation.js';
import { csrfTokenFor } from './upload-config.js';
import { initRepeaters } from './form-repeater.js';
import { initWizard } from './form-wizard.js';
import { initOtps } from './form-otp.js';
import { initKeyValues } from './form-key-value.js';
import { initSignatures } from './form-signature.js';

// Returns the form's validation (validation.js): validate(), check(), reset(), destroy().
export async function initForm(element, options) {
  // Before the fields are read: a signature's input changes its rules.
  initSignatures(element);
  const summary = options.errorSummary ? element.querySelector('.caelrik-error-summary') : null;
  // With an error summary, the summary is announced and focused instead: no live region
  // per field (several would be announced at once).
  const validation = createValidation(element, { labels: options.labels, liveRegions: !summary });
  const showErrors = summary ? initErrorSummary(summary) : null;

  // A failed check of the whole form (a submit): open the sections of the invalid fields,
  // show the first one's wizard step, then the summary takes focus, or the first field.
  element.addEventListener('caelrik:invalid', ({ detail }) => {
    for (const field of detail.fields) {
      reveal(field.element, { step: false });
    }
    if (showErrors) {
      element.caelrikWizard?.showStepOf(detail.fields[0].element);
      showErrors(detail.fields);
    } else {
      focusField(detail.fields[0].element);
    }
  });
  element.addEventListener('caelrik:valid', () => showErrors?.([]));

  // A wizard checks each step's fields before the next one.
  element.caelrikWizard = initWizard(element, validation, {
    onInvalid: (fields) => (showErrors ? showErrors(fields) : focusField(fields[0].element)),
    onValid: () => showErrors?.([]),
  });

  // Rows added to a repeater get the same set-up as the form's own fields.
  initRepeaters(element, (row) => enhanceFields(element, row));

  // Quill and FilePond are large: load them only for forms that use them.
  const enhancements = [enhanceFields(element, element)];
  if (element.querySelector('textarea[data-caelrik-editor]')) {
    enhancements.push(import('./editor.js').then(({ initEditors }) => initEditors(element)));
  }
  if (element.querySelector('input[type="file"][data-caelrik-upload]')) {
    const token = csrfTokenFor(element, options);
    enhancements.push(import('./upload.js').then(({ initUploads }) => initUploads(element, token)));
  }
  await Promise.all(enhancements);

  return validation;
}

// Sets up the fields in a container (the form, or a repeater's new row): input masks, date
// ranges, range values, one-time codes, key-value lists, and searchable selects (loaded on
// demand).
function enhanceFields(form, container) {
  initOtps(container);
  initSignatures(container);
  initKeyValues(container);

  // Date ranges: the end picker starts at the start (also for old input and after a reset),
  // and an end already checked is checked again when the start changes.
  for (const end of container.querySelectorAll('input[data-caelrik-after]')) {
    const start = form.querySelector(end.getAttribute('data-caelrik-after'));
    if (start) {
      const ownMin = end.getAttribute('min');
      const followStart = () => {
        const min = [start.value, ownMin].filter(Boolean).sort(compareValues).pop();
        if (min) {
          end.setAttribute('min', min);
        } else {
          end.removeAttribute('min');
        }
      };
      start.addEventListener('change', () => {
        followStart();
        if (end.classList.contains('is-invalid') || end.classList.contains('is-valid')) {
          form.caelrikValidation?.validateField(end);
        }
      });
      // A reset changes the value without a change event, after the reset event.
      form.addEventListener('reset', () => setTimeout(followStart));
      followStart();
    }
  }

  // Range fields show their value after the label.
  for (const output of container.querySelectorAll('output.caelrik-range-value')) {
    const input = document.getElementById(output.htmlFor.value);
    if (input) {
      const show = () => {
        output.textContent = input.value;
      };
      input.addEventListener('input', show);
      // A reset changes the value without an input event, after the reset event.
      form.addEventListener('reset', () => setTimeout(show));
      show();
    }
  }

  // Input masks (Inputmask), searchable selects (Tom Select), Markdown fields (marked,
  // DOMPurify) and code fields (CodeMirror) load on demand.
  const loads = [];
  const masked = container.querySelectorAll('[data-caelrik-mask]');
  if (masked.length > 0) {
    loads.push(import('inputmask').then(({ default: Inputmask }) => {
      for (const input of masked) {
        Inputmask(input.getAttribute('data-caelrik-mask')).mask(input);
      }
    }));
  }
  if (container.querySelector('select[data-caelrik-select]')) {
    loads.push(import('./select.js').then(({ initSelects }) => initSelects(container)));
  }
  if (container.querySelector('textarea[data-caelrik-markdown]')) {
    loads.push(import('./form-markdown.js').then(({ initMarkdowns }) => initMarkdowns(container)));
  }
  if (container.querySelector('textarea[data-caelrik-code]')) {
    loads.push(import('./form-code.js').then(({ initCodes }) => initCodes(container)));
  }
  if (container.querySelector('input[type="file"][data-caelrik-image-editor]')) {
    loads.push(import('./form-image.js').then(({ initImageEditors }) => initImageEditors(container)));
  }
  return Promise.all(loads);
}

// The error summary: filled and focused after a failed check, focused on load when the
// server rendered errors, and its links move focus to the field (or its editor).
// Returns showErrors(fields): fills the summary with these fields' messages and focuses it,
// or hides it when there are none.
function initErrorSummary(summary) {
  const showErrors = (fields) => {
    const errors = fields
      .map((field) => ({ id: field.element.id, message: field.message ?? '' }))
      .filter(({ id, message }) => id && message);
    renderErrorSummary(summary, errors);
    if (errors.length > 0) {
      summary.focus();
    }
  };

  summary.addEventListener('click', (event) => {
    const link = event.target.closest('a[href^="#"]');
    const field = link && document.getElementById(link.getAttribute('href').slice(1));
    if (!field) {
      return;
    }
    event.preventDefault();
    focusField(field);
  });

  if (!summary.hidden) {
    summary.focus();
  }

  return showErrors;
}

// Focuses a field, or its rich text editor, after showing it.
function focusField(field) {
  reveal(field);
  (field.caelrikEditor?.root ?? field).focus();
}

// Shows an element: its wizard step (unless step is false), and the collapsed sections
// (<details>) around it.
function reveal(element, { step = true } = {}) {
  if (step) {
    element.closest('form')?.caelrikWizard?.showStepOf(element);
  }
  for (let details = element.closest('details'); details; details = details.parentElement.closest('details')) {
    details.open = true;
  }
  // A Markdown field shown as its preview goes back to its text.
  if (element.closest('.caelrik-markdown-write')?.hidden) {
    element.closest('.caelrik-markdown').querySelector('.caelrik-markdown-tab')?.click();
  }
}
