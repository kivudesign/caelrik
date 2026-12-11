// What went wrong with a component's endpoint, said to the developer in the console: what was
// asked, what came back, and what to check. A grid, a list, a chart or a gauge reads its data
// from a URL; when the answer cannot be used, the same few causes come back again and again: a
// wrong route, a refused request, a server error, or a page that is not JSON (a login page,
// PHP's error page, a notice printed before the JSON).

// What each component's endpoint answers, to say how to fix it.
const ANSWERS = {
  grid: 'answer it with json_encode($grid->respond($source, $_GET)): {"data": [...], "meta": {...}}',
  listview: 'answer it with json_encode($list->respond($source, $_GET)): {"data": [...], "meta": {...}}',
  chart: 'answer it with json_encode([\'data\' => $chart->toData()])',
  gauge: 'answer it with {"value": 81}',
  select: 'answer it with json_encode($field->respond($source, $_GET)): {"data": [{"value": "...", "label": "..."}]}',
};

const STATUS_HINTS = {
  401: 'the user is not signed in: the request sends the session cookie, so check the route\'s authentication',
  403: 'the request was refused: check that the user may see this data',
  404: 'no route answers this URL: check the URL given to url(), and the route',
  405: 'the route does not answer GET',
  419: 'the session or the CSRF token expired',
};

function hint(status) {
  if (STATUS_HINTS[status]) {
    return STATUS_HINTS[status];
  }
  return status >= 500
    ? 'the endpoint failed: see the server\'s error log'
    : 'check the route and what it answers';
}

// The message for an answer that cannot be used, or null when it can. `answer` is what was read:
// {status, contentType, json} where json is undefined when the body is not JSON.
export function endpointProblem(component, id, url, { status, contentType = '', json }) {
  const what = `Caelrik: ${component} #${id}: ${url}`;
  const answers = ANSWERS[component] ?? 'check what it answers';
  if (!status) {
    return `${what} could not be reached: the server is down, the network failed, or the request was blocked (another origin without CORS, a Content Security Policy's connect-src).`;
  }
  if (status >= 400) {
    return `${what} answered ${status}: ${hint(status)}.`;
  }
  if (json === undefined) {
    const type = contentType.split(';')[0].trim() || 'no Content-Type';
    return `${what} answered ${status} with ${type}, not JSON: a login page, an error page, or a PHP notice printed before the JSON? Send the header Content-Type: application/json and ${answers}.`;
  }
  if (['grid', 'listview', 'select'].includes(component) && !Array.isArray(json?.data)) {
    return `${what} answered JSON without a "data" list: ${answers}.`;
  }
  if (component === 'chart' && (json === null || typeof json !== 'object' || !('data' in json))) {
    return `${what} answered JSON without "data": ${answers}.`;
  }
  return null;
}

// Reads a fetch() Response: its JSON, or an Error whose message is endpointProblem()'s.
export async function readEndpoint(response, component, id, url) {
  const contentType = response.headers.get('Content-Type') ?? '';
  const text = await response.text().catch(() => '');
  let json;
  try {
    json = text === '' ? undefined : JSON.parse(text);
  } catch {
    json = undefined;
  }
  const problem = endpointProblem(component, id, url, { status: response.status, contentType, json });
  if (problem) {
    throw new EndpointError(problem);
  }
  return json;
}

// A request that could not be sent at all (fetch() rejected): the same message as status 0.
export function unreachable(component, id, url) {
  return new EndpointError(endpointProblem(component, id, url, { status: 0 }));
}

export class EndpointError extends Error {
  constructor(message) {
    super(message);
    this.name = 'EndpointError';
  }
}

// Logs a failure once per message, so that a refresh() every few seconds does not fill the
// console with the same line.
const logged = new Set();
export function reportEndpointError(error) {
  const message = error instanceof EndpointError ? error.message : String(error?.message ?? error);
  if (logged.has(message)) {
    return;
  }
  logged.add(message);
  console.error(message);
}

// Says, where the user sees it, that a component's data could not be loaded: a message and a
// button that asks again (texts: {loadFailed, retry}), before `anchor` in `element`. Shown
// once: a refresh() that fails again leaves it, and the focus on its button. The next answer
// that can be used removes it (clearLoadFailure()).
export function showLoadFailure(element, anchor, texts, retry) {
  if (element.querySelector(':scope > .caelrik-load-failed')) {
    return;
  }
  const box = document.createElement('div');
  box.className = 'caelrik-load-failed';
  box.setAttribute('role', 'alert');
  const message = document.createElement('span');
  message.textContent = texts?.loadFailed ?? 'The data could not be loaded.';
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'btn btn-sm btn-outline-secondary caelrik-action-button';
  button.textContent = texts?.retry ?? 'Try again';
  button.addEventListener('click', retry);
  box.append(message, ' ', button);
  element.insertBefore(box, anchor?.parentNode === element ? anchor : null);
}

// Removes the message, once the data came. The focus, on its button, goes to the component.
export function clearLoadFailure(element) {
  const box = element.querySelector(':scope > .caelrik-load-failed');
  if (!box) {
    return;
  }
  if (box.contains(document.activeElement)) {
    element.setAttribute('tabindex', '-1');
    element.focus();
  }
  box.remove();
}
