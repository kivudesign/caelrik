import {
  buildSelectConfig, fetchOptions, isNewTag, optionsUrl, renderAddOption,
} from '../../resources/js/select-config.js';

describe('searchable select config', () => {
  test('local choices: Tom Select defaults, removable tags on multiple selects', () => {
    expect(buildSelectConfig({ multiple: false }, {})).toEqual({
      plugins: [], maxOptions: null, allowEmptyOption: false, refreshThrottle: 0,
    });
    expect(buildSelectConfig({ multiple: true }, { placeholder: 'Pick' })).toMatchObject({
      plugins: ['remove_button'],
      placeholder: 'Pick',
    });
  });

  test('remote choices: value and label fields, preloaded on focus', () => {
    const config = buildSelectConfig({ multiple: false }, { url: '/people' });
    expect(config).toMatchObject({ valueField: 'value', labelField: 'label', searchField: ['label'], preload: 'focus' });
  });

  test('the remote URL keeps its own query string', () => {
    expect(optionsUrl('/people?team=2', 'a&b', 'https://example.com/form'))
      .toBe('https://example.com/people?team=2&search=a%26b');
  });

  test('fetchOptions maps {data} to strings, and fails on HTTP errors', async () => {
    const answer = (status, body, type = 'application/json') => async () => ({
      ok: status < 400, status, headers: new Map([['Content-Type', type]]), text: async () => body,
    });
    const ok = jest.fn(answer(200, JSON.stringify({ data: [{ value: 1, label: 'Ada', email: 'x' }] })));
    await expect(fetchOptions('/people', 'a', ok)).resolves.toEqual([{ value: '1', label: 'Ada' }]);

    const error = jest.spyOn(console, 'error').mockImplementation(() => {});
    await expect(fetchOptions('/people', 'a', answer(403, ''), 'owner')).rejects
      .toThrow('Caelrik: select #owner: /people answered 403: the request was refused');
    await expect(fetchOptions('/people', 'a', answer(200, '<html>', 'text/html'), 'owner')).rejects
      .toThrow('answered 200 with text/html, not JSON');
    expect(error).toHaveBeenCalledTimes(2);
    error.mockRestore();
  });

  test('tags: free text, at most max, an "Add" line from the add text', () => {
    const config = buildSelectConfig({ multiple: true }, { tags: true, max: 3, add: 'Ajouter %s ?' });
    expect(config).toMatchObject({ createOnBlur: true, persist: false, maxItems: 3 });
    expect(config.create(' php ')).toEqual({ value: 'php', text: 'php' });
    expect(buildSelectConfig({ multiple: true }, { tags: true, url: '/t' }).create('a')).toEqual({ value: 'a', label: 'a' });
    expect(buildSelectConfig({ multiple: true }, { tags: true }).maxItems).toBeNull();

    const escape = (text) => text.replace(/&/g, '&amp;');
    expect(renderAddOption('Ajouter %s ?', 'R&D', escape)).toBe('<div class="create" role="option">Ajouter <strong>R&amp;D</strong> ?</div>');
    expect(config.render.option_create({ input: 'go' }, escape)).toContain('<strong>go</strong> ?');
  });

  test('isNewTag ignores case and surrounding spaces', () => {
    expect(isNewTag('PHP', ['php', 'go'])).toBe(false);
    expect(isNewTag(' go ', ['php', 'go'])).toBe(false);
    expect(isNewTag('   ', [])).toBe(false);
    expect(isNewTag('rust', ['php'])).toBe(true);
  });

  test('a failed load still ends the loading state', async () => {
    const error = jest.spyOn(console, 'error').mockImplementation(() => {});
    const config = buildSelectConfig({ multiple: false }, { url: '/people' }, async () => ({ ok: false, status: 500 }));
    await new Promise((resolve) => config.load('a', resolve));
    expect(error).toHaveBeenCalled();
    error.mockRestore();
  });
});
