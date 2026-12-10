// Runs in the <head> of every demo page (site/demos/build.php), right after caelrik.css and
// before the page renders: ?mode=dark sets Bootstrap's dark mode.
(function () {
  var params = new URLSearchParams(window.location.search);
  var mode = params.get('mode') === 'dark' ? 'dark' : 'light';
  document.documentElement.setAttribute('data-bs-theme', mode);

  // The example app (site/public/example/): its links to other pages, and the demo in a frame
  // (the Admin layout), keep the mode; its light and dark switch shows the current one.
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('a[href$=".html"]').forEach(function (link) {
      if (!/^[a-z]+:/i.test(link.getAttribute('href'))) {
        link.setAttribute('href', link.getAttribute('href') + '?mode=' + mode);
      }
    });
    document.querySelectorAll('iframe[src$=".html"]').forEach(function (frame) {
      frame.setAttribute('src', frame.getAttribute('src') + '?mode=' + mode);
    });
    // The example's switch (.btn-group "Color mode"): its links go to ?mode=light or dark.
    document.querySelectorAll('[data-example-mode], [aria-label="Color mode"] a[href*="mode="]').forEach(function (link) {
      var own = link.getAttribute('data-example-mode')
        || new URL(link.getAttribute('href'), window.location.href).searchParams.get('mode');
      var current = own === mode;
      link.classList.toggle('btn-secondary', current);
      link.classList.toggle('btn-outline-secondary', !current);
      if (current) {
        link.setAttribute('aria-current', 'true');
      } else {
        link.removeAttribute('aria-current');
      }
    });
  });
}());

// Operations on a server, as timers (examples/plain/jobs.php does the same with the session):
// a POST starts one, a GET says where it is: {value, max, status, state}. The progress demo's
// (demo-api/progress/{id}) is the example's export.
var caelrikJobs = (function () {
  var JOBS = {
    export: {
      max: 12, seconds: 8, failsAt: null, running: 'Writing page {next} of {max}',
      done: 'The report is ready: members.pdf, 12 pages.',
    },
    import: {
      max: 500, seconds: 6, failsAt: 312, running: '{value} of {max} rows read',
      failed: 'Row 312: "ada@example" is not an e-mail address. 311 contacts were imported.',
    },
  };
  var started = {};
  var progress = function (name) {
    var spec = JOBS[name] || JOBS.export;
    if (!started[name]) {
      return null;
    }
    var value = Math.min(spec.max, Math.floor((Date.now() - started[name]) / 1000 / spec.seconds * spec.max));
    if (spec.failsAt !== null && value >= spec.failsAt) {
      return { value: spec.failsAt, max: spec.max, status: spec.failed, state: 'failed' };
    }
    if (value >= spec.max) {
      return { value: value, max: spec.max, status: spec.done, state: 'done' };
    }
    return {
      value: value, max: spec.max, state: 'running',
      status: spec.running.replace('{value}', value).replace('{next}', value + 1).replace('{max}', spec.max),
    };
  };
  // A POST starts it and answers which progress follows it; a GET says where it is.
  return function (method, name, id, url) {
    if (method !== 'GET' && method !== 'HEAD') {
      started[name] = Date.now();
      return {
        status: 202,
        body: {
          message: name === 'import' ? 'The import started.' : 'The export started.',
          progress: { id: id, url: url },
        },
      };
    }
    var now = progress(name);
    return now ? { status: 200, body: now } : { status: 404, body: { message: 'This operation has not started.' } };
  };
}());

// The example app (site/public/example/: the plain PHP example, as static pages): its endpoints
// are at demo-api/example/. What its pages ask for when they open is in answers.json
// (site/demos/example/build.php): the grid's rows, which are sorted, searched and paged here
// as the endpoint does, the calendar's events, the org chart's teams, the gauges' values and
// order 1042's steps. Its operations (/jobs/export, /jobs/import) are timers (caelrikJobs). A change is refused with a
// message: there is no server to save it.
var caelrikExample = (function () {
  var script = document.currentScript;
  var NO_SERVER = 'This copy of the example has no server, so nothing is saved: run the example on your computer to try it.';
  var loaded = null;
  var answers = function () {
    if (!loaded) {
      loaded = window.fetch(new URL('../example/answers.json', script.src).href)
        .then(function (response) { return response.json(); })
        .catch(function () { return {}; });
    }
    return loaded;
  };
  var pathOf = function (url) {
    var at = url.pathname.indexOf('/demo-api/example/');
    return at === -1 ? null : url.pathname.slice(at + '/demo-api/example'.length);
  };
  var json = function (status, value) {
    return { status: status, type: 'application/json', text: JSON.stringify(value) };
  };

  // DataTables' server-side request (draw, start, length, order[i], columns[i], search[value]),
  // answered as Grid::respond() does: {data, meta}.
  var grid = function (rows, params) {
    var columns = [];
    for (var i = 0; params.has('columns[' + i + '][data]'); i += 1) {
      columns.push({
        data: params.get('columns[' + i + '][data]'),
        searchable: params.get('columns[' + i + '][searchable]') !== 'false',
      });
    }
    var search = (params.get('search[value]') || '').trim().toLowerCase();
    var found = rows.filter(function (row) {
      return search === '' || columns.some(function (column) {
        return column.searchable && String(row[column.data] === null || row[column.data] === undefined ? '' : row[column.data])
          .toLowerCase().indexOf(search) !== -1;
      });
    });
    var order = [];
    for (var j = 0; params.has('order[' + j + '][column]'); j += 1) {
      var column = columns[Number(params.get('order[' + j + '][column]'))];
      if (column) {
        order.push({ field: column.data, descending: params.get('order[' + j + '][dir]') === 'desc' });
      }
    }
    found.sort(function (a, b) {
      for (var k = 0; k < order.length; k += 1) {
        var x = a[order[k].field];
        var y = b[order[k].field];
        var compared = typeof x === 'number' && typeof y === 'number'
          ? x - y
          : String(x === null || x === undefined ? '' : x).localeCompare(String(y === null || y === undefined ? '' : y));
        if (compared !== 0) {
          return order[k].descending ? -compared : compared;
        }
      }
      return 0;
    });
    var start = Math.max(0, Number(params.get('start')) || 0);
    var length = Number(params.get('length'));
    length = length > 0 ? length : found.length;
    return {
      data: found.slice(start, start + length),
      meta: {
        page: Math.floor(start / Math.max(length, 1)) + 1,
        perPage: length,
        total: rows.length,
        filtered: found.length,
        draw: Number(params.get('draw')) || 0,
        sort: order.map(function (rule) { return (rule.descending ? '-' : '') + rule.field; }),
        search: search || null,
        filters: {},
        conditions: [],
      },
    };
  };

  // Order 1042 (examples/plain/orders.php): a POST places it, a GET of its events says where it
  // is, from its steps in answers.json, at the time of this page. url is the order's URL.
  var orderPlaced = null;
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var order = function (method, url) {
    var events = /\/events$/.test(url.pathname);
    if (!events && method === 'GET') {
      return Promise.resolve(json(405, {}));
    }
    if (!events) {
      orderPlaced = Date.now();
    }
    return answers().then(function (all) {
      var spec = all['/orders/1042/steps'];
      if (!spec) {
        return json(404, { message: NO_SERVER });
      }
      var seconds = orderPlaced === null ? 0 : (Date.now() - orderPlaced) / 1000;
      var reached = spec.steps[0][1];
      spec.steps.forEach(function (step) {
        if (step[0] <= seconds) {
          reached = step[1];
        }
      });
      // The times the steps were reached, here.
      var now = JSON.parse(JSON.stringify(reached));
      now.events.forEach(function (event) {
        if (event.datetime && spec.at[event.key] !== undefined) {
          var at = new Date(orderPlaced + spec.at[event.key] * 1000);
          event.datetime = at.toISOString();
          event.time = pad(at.getHours()) + ':' + pad(at.getMinutes()) + ':' + pad(at.getSeconds());
        }
      });
      if (events) {
        return json(200, now);
      }
      return json(202, {
        message: 'Order 1042 is placed.',
        timeline: {
          id: 'order-timeline', url: url.pathname + '/events', refresh: 1, events: now.events,
        },
      });
    });
  };

  var answer = function (method, url, params) {
    var path = pathOf(url);
    if (path === '/orders/1042' || path === '/orders/1042/events') {
      return order(method, url);
    }
    var job = /^\/jobs\/(export|import)$/.exec(path);
    if (job) {
      var done = caelrikJobs(method, job[1], job[1] + '-progress', url.pathname);
      return Promise.resolve(json(done.status, done.body));
    }
    if (method !== 'GET' && method !== 'HEAD') {
      return Promise.resolve(json(422, { message: NO_SERVER }));
    }
    return answers().then(function (all) {
      var found = Object.prototype.hasOwnProperty.call(all, path) ? all[path] : null;
      if (!found) {
        return json(404, { message: NO_SERVER });
      }
      if (found.rows) {
        return json(200, grid(found.rows, params));
      }
      var text = found.body;
      // A gauge's value moves a little at each refresh.
      if (path.indexOf('/gauges/') === 0) {
        var value = JSON.parse(text);
        value.value = Math.max(0, Math.round(value.value * (0.85 + Math.random() * 0.3)));
        text = JSON.stringify(value);
      }
      return { status: 200, type: found.type, text: text };
    });
  };

  // A form sent as a page (without the components' scripts) is not sent: it says why.
  window.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement)
      || pathOf(new URL(form.action, window.location.href)) === null) {
      return;
    }
    event.preventDefault();
    var note = form.nextElementSibling && form.nextElementSibling.hasAttribute('data-example-no-server')
      ? form.nextElementSibling
      : form.insertAdjacentElement('afterend', document.createElement('p'));
    note.setAttribute('data-example-no-server', '');
    note.setAttribute('role', 'status');
    note.className = 'alert alert-info small mt-2';
    note.textContent = NO_SERVER;
  });

  return {
    handles: function (url) { return pathOf(url) !== null; },
    // A page of the example as a link that updates a part of it fetches it (?period=week):
    // site/demos/example/build.php rendered it; null when it did not.
    page: function (url) {
      var name = /\/example\/([a-z0-9-]+)\.html$/.exec(url.pathname);
      if (!name) {
        return Promise.resolve(null);
      }
      var prefix = 'ajax:' + (name[1] === 'index' ? '/' : '/' + name[1]) + '?';
      // The page rendered with the most of the request's parameters, and none it does not have
      // (?period=month&visits=year takes the one for ?visits=year).
      return answers().then(function (all) {
        var best = null;
        var most = -1;
        Object.keys(all).forEach(function (key) {
          if (key.indexOf(prefix) !== 0) {
            return;
          }
          var params = new URLSearchParams(key.slice(prefix.length));
          var count = 0;
          var matches = true;
          params.forEach(function (value, param) {
            count += 1;
            matches = matches && url.searchParams.get(param) === value;
          });
          if (matches && count > most) {
            best = all[key].body;
            most = count;
          }
        });
        return best;
      });
    },
    order: order,
    answer: answer,
  };
}());

// Demos run without a server: requests to demo-api/ (Action::request() in the demos) are
// answered here with a message, and nothing is saved.
(function () {
  var send = window.fetch.bind(window);
  var liveValue = 42;
  var gaugeValues = {};
  var diagramStep = 0;
  window.fetch = function (resource, init) {
    var url = new URL(typeof resource === 'string' || resource instanceof URL ? String(resource) : resource.url,
      window.location.href);
    // A link that updates a part of the page (Action::ajax(), Chart::ajax()), in the example app.
    if (init && init.headers && init.headers['X-Caelrik-Target']) {
      return caelrikExample.page(url).then(function (html) {
        return html === null
          ? send(resource, init)
          : new Response(html, { status: 200, headers: { 'Content-Type': 'text/html' } });
      });
    }
    if (url.pathname.indexOf('/demo-api/') === -1) {
      return send(resource, init);
    }
    if (caelrikExample.handles(url)) {
      var method = ((init && init.method) || (typeof resource === 'string' ? 'GET' : resource.method) || 'GET').toUpperCase();
      return caelrikExample.answer(method, url, url.searchParams).then(function (result) {
        return new Response(result.text, { status: result.status, headers: { 'Content-Type': result.type } });
      });
    }
    // An operation the progress demo follows (demo-api/progress/{id}): a timer.
    var operation = /\/demo-api\/progress\/([\w-]+)$/.exec(url.pathname);
    if (operation) {
      var verb = ((init && init.method) || 'GET').toUpperCase();
      var told = caelrikJobs(verb, operation[1], operation[1], url.pathname);
      return Promise.resolve(new Response(JSON.stringify(told.body), {
        status: told.status, headers: { 'Content-Type': 'application/json' },
      }));
    }
    // Order 1042, which the live timeline demo follows (demo-api/orders/1042): the example's.
    if (/\/demo-api\/orders\/1042(\/events)?$/.test(url.pathname)) {
      var placing = ((init && init.method) || 'GET').toUpperCase();
      return caelrikExample.order(placing, url).then(function (result) {
        return new Response(result.text, { status: result.status, headers: { 'Content-Type': result.type } });
      });
    }
    // A live gauge (Gauge::url()->refresh()): {"value": 81}, a value of its own that moves a little.
    if (url.pathname.indexOf('/demo-api/gauge/') !== -1) {
      var name = url.pathname.split('/').pop();
      gaugeValues[name] = Math.max(5, Math.min(98, (gaugeValues[name] || 60) + Math.round((Math.random() - 0.5) * 24)));
      return Promise.resolve(new Response(JSON.stringify({ value: gaugeValues[name] }), {
        status: 200, headers: { 'Content-Type': 'application/json' },
      }));
    }
    // A live diagram (Diagram::url()->refresh()): the order moves on a step each time, then
    // starts again.
    if (url.pathname.indexOf('/demo-api/diagram/') !== -1) {
      var steps = ['paid', 'stock', 'pack', 'ship', 'end'];
      diagramStep = (diagramStep + 1) % steps.length;
      return Promise.resolve(new Response(JSON.stringify({
        current: steps[diagramStep], done: steps.slice(0, diagramStep),
      }), { status: 200, headers: { 'Content-Type': 'application/json' } }));
    }
    // The chart periods demo (site/demos/chart-periods.php): its sales for the period asked for,
    // as the demo builds them.
    if (/\/demo-api\/chart\/sales$/.test(url.pathname)) {
      var period = url.searchParams.get('period') || 'week';
      var periods = {
        today: [['8h', '10h', '12h', '14h', '16h', '18h'], 12],
        week: [['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 140],
        month: [['Week 1', 'Week 2', 'Week 3', 'Week 4'], 900],
        year: [['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], 3800],
      };
      var chosen = periods[period] || periods.week;
      return Promise.resolve(new Response(JSON.stringify({
        data: {
          labels: chosen[0],
          datasets: [{ label: 'Sales', data: chosen[0].map(function (label, index) {
            return Math.round(chosen[1] * (1 + 0.35 * Math.sin(index * 1.3)));
          }) }],
        },
      }), { status: 200, headers: { 'Content-Type': 'application/json' } }));
    }
    // A live chart (Chart::url()->refresh()): a value that moves a little each time.
    if (url.pathname.indexOf('/demo-api/chart/') !== -1) {
      liveValue = Math.max(5, Math.min(95, liveValue + Math.round((Math.random() - 0.5) * 30)));
      return Promise.resolve(new Response(JSON.stringify({
        data: { labels: ['CPU'], datasets: [{ label: 'Load', data: [liveValue] }] },
      }), { status: 200, headers: { 'Content-Type': 'application/json' } }));
    }
    // A grid cell edit (Grid::inlineEdit()), a new grid row (Grid::addRows()) or a board move
    // is accepted quietly: the component announces it.
    var form = init && init.body instanceof FormData ? init.body : null;
    var edit = form !== null && (form.has('field') || form.has('column') || Array.from(form.keys()).some(function (key) {
      return key.indexOf('values[') === 0;
    }));
    // A new Gantt task (Gantt::createUrl()) needs an id.
    var created = /\/demo-api\/tasks$/.test(url.pathname);
    var body = edit ? '{}' : JSON.stringify(created
      ? { id: 'demo-' + Date.now(), message: 'Added. This demo has no server, so nothing was saved.' }
      : { message: 'Done. This demo has no server, so nothing was saved.' });
    return new Promise(function (resolve) {
      setTimeout(function () {
        resolve(new Response(body, { status: 200, headers: { 'Content-Type': 'application/json' } }));
      }, 300);
    });
  };
}());

// The File Manager's demo (FileManager::url('demo-api/elfinder')): elFinder's connector,
// answered in the browser from a sample folder kept in memory. elFinder talks to it with
// XMLHttpRequest (through jQuery), so requests to demo-api/elfinder are answered here.
// Browsing, the tree, search, info and previews work; changes are refused with a message.
(function () {
  var NOW = Math.floor(Date.UTC(2026, 10, 2, 9, 30) / 1000);
  var SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="120" viewBox="0 0 160 120">'
    + '<rect width="160" height="120" rx="12" fill="#0d6efd"/><circle cx="52" cy="48" r="18" fill="#fff"/>'
    + '<path d="M20 104 62 66l22 20 22-26 34 44z" fill="#cfe2ff"/></svg>';
  var ENTRIES = [
    { path: '', name: 'Demo files', dir: true },
    { path: 'Documents', dir: true },
    { path: 'Images', dir: true },
    { path: 'Reports', dir: true },
    { path: 'Reports/2026', dir: true },
    { path: 'welcome.md', mime: 'text/x-markdown', content: '# Welcome\n\nThis folder lives in your browser: browse it, search it, preview the files.\nChanges are not saved: the demo has no server.\n' },
    { path: 'archive.zip', mime: 'application/zip', size: 482113 },
    { path: 'Documents/notes.txt', mime: 'text/plain', content: 'Meeting notes\n\n- Ship the File Manager theme\n- Check dark mode\n- Write the docs\n' },
    { path: 'Documents/budget.csv', mime: 'text/csv', content: 'Month,Budget,Spent\nJanuary,1200,1100\nFebruary,1200,1350\nMarch,1500,1420\n' },
    { path: 'Documents/contract.pdf', mime: 'application/pdf', size: 48213 },
    { path: 'Documents/letter.docx', mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', size: 23140 },
    { path: 'Images/logo.svg', mime: 'image/svg+xml', content: SVG },
    { path: 'Reports/summary.pptx', mime: 'application/vnd.openxmlformats-officedocument.presentationml.presentation', size: 912004 },
    { path: 'Reports/2026/q1.xlsx', mime: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', size: 31877 },
    { path: 'Reports/2026/q2.xlsx', mime: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', size: 33104 },
  ];
  var REFUSED = 'This demo has no server, so nothing was saved.';

  var hash = function (path) {
    return 'l1_' + btoa(path === '' ? '/' : path).replace(/=+$/, '').replace(/\+/g, '-').replace(/\//g, '_');
  };
  var parentOf = function (path) {
    return path.indexOf('/') === -1 ? '' : path.slice(0, path.lastIndexOf('/'));
  };
  var byHash = {};
  ENTRIES.forEach(function (entry) { byHash[hash(entry.path)] = entry; });
  var children = function (path) {
    return ENTRIES.filter(function (entry) { return entry.path !== '' && parentOf(entry.path) === path; });
  };
  var info = function (entry) {
    var file = {
      name: entry.name || entry.path.split('/').pop(),
      hash: hash(entry.path),
      mime: entry.dir ? 'directory' : entry.mime,
      ts: NOW - ENTRIES.indexOf(entry) * 86400,
      size: entry.dir ? 0 : (entry.size || entry.content.length),
      read: 1,
      write: 1,
      locked: entry.path === '' ? 1 : 0,
    };
    if (entry.path === '') {
      file.volumeid = 'l1_';
      file.isroot = 1;
    } else {
      file.phash = hash(parentOf(entry.path));
    }
    if (entry.dir && children(entry.path).some(function (child) { return child.dir; })) {
      file.dirs = 1;
    }
    // Images are previewed from their own URL: no server to ask.
    if (entry.mime === 'image/svg+xml') {
      file.url = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(entry.content);
    }
    return file;
  };
  var dirs = ENTRIES.filter(function (entry) { return entry.dir; });
  var options = {
    path: 'Demo files', url: '', tmbUrl: '', separator: '/', disabled: [], copyOverwrite: 1, uploadOverwrite: 1,
    uploadMaxSize: 2097152, uploadMaxConn: 1, archivers: { create: [], extract: [] },
  };

  // An answer to one connector command: [body, content type].
  var answer = function (params) {
    var cmd = params.get('cmd');
    var target = byHash[params.get('target')] || ENTRIES[0];
    switch (cmd) {
      case 'open': {
        var seen = {};
        var files = dirs.concat(children(target.path)).filter(function (entry) {
          var known = seen[entry.path];
          seen[entry.path] = true;
          return !known;
        }).map(info);
        var opened = { cwd: info(target), files: files, options: options };
        if (params.get('init')) {
          opened.api = '2.1';
          opened.uplMaxSize = '2M';
          opened.netDrivers = [];
        }
        return [opened];
      }
      case 'tree':
        return [{ tree: children(target.path).filter(function (entry) { return entry.dir; }).map(info) }];
      case 'parents':
        return [{ tree: dirs.map(info) }];
      case 'ls': {
        var list = {};
        children(target.path).forEach(function (entry) { list[hash(entry.path)] = info(entry).name; });
        return [{ list: list }];
      }
      case 'search': {
        var q = (params.get('q') || '').toLowerCase();
        return [{ files: ENTRIES.filter(function (entry) {
          return entry.path !== '' && info(entry).name.toLowerCase().indexOf(q) !== -1;
        }).map(info) }];
      }
      case 'info':
        return [{ files: params.getAll('targets[]').map(function (h) { return byHash[h]; }).filter(Boolean).map(info) }];
      case 'size': {
        var inside = ENTRIES.filter(function (entry) { return !entry.dir && (target.path === '' || entry.path.indexOf(target.path + '/') === 0 || entry === target); });
        return [{
          size: inside.reduce(function (sum, entry) { return sum + info(entry).size; }, 0),
          fileCnt: inside.length,
          dirCnt: dirs.length,
        }];
      }
      case 'get':
        return [{ content: target.content || '' }];
      case 'file':
        return [target.content || '', target.mime || 'application/octet-stream'];
      case 'dim':
        return [{ dim: '160x120' }];
      default:
        return [{ error: REFUSED }];
    }
  };

  var isDemo = function (url) {
    return new URL(url, window.location.href).pathname.indexOf('/demo-api/elfinder') !== -1;
  };
  var set = function (xhr, name, value) {
    Object.defineProperty(xhr, name, { value: value, configurable: true });
  };

  class DemoRequest extends window.XMLHttpRequest {
    open(method, url, ...rest) {
      var target = new URL(url, window.location.href);
      if (isDemo(url)) {
        this.demo = { url: target };
      } else if (caelrikExample.handles(target)) {
        // The example app's endpoints: the grid's rows (DataTables asks with jQuery).
        this.demo = { url: target, example: String(method).toUpperCase() };
      } else {
        this.demo = null;
      }
      if (!this.demo) {
        super.open(method, url, ...rest);
      }
    }

    setRequestHeader(name, value) {
      if (!this.demo) {
        super.setRequestHeader(name, value);
      }
    }

    send(body) {
      if (!this.demo) {
        super.send(body);
        return;
      }
      var params = new URLSearchParams(this.demo.url.search);
      if (body instanceof FormData) {
        body.forEach(function (value, key) { params.append(key, value); });
      } else if (typeof body === 'string') {
        new URLSearchParams(body).forEach(function (value, key) { params.append(key, value); });
      }
      var xhr = this;
      if (this.demo.example) {
        caelrikExample.answer(this.demo.example, this.demo.url, params).then(function (result) {
          xhr.reply(result.status, result.type, result.text);
        });
        return;
      }
      var result = answer(params);
      this.reply(200, result[1] || 'application/json', result[1] === undefined ? JSON.stringify(result[0]) : result[0]);
    }

    reply(status, type, text) {
      this.demo.type = type;
      var response = text;
      if (this.responseType === 'arraybuffer') {
        response = new TextEncoder().encode(text).buffer;
      } else if (this.responseType === 'blob') {
        response = new Blob([text], { type: type });
      } else if (this.responseType === 'json') {
        response = JSON.parse(text);
      }
      var xhr = this;
      setTimeout(function () {
        set(xhr, 'readyState', 4);
        set(xhr, 'status', status);
        set(xhr, 'statusText', status < 400 ? 'OK' : 'Error');
        set(xhr, 'response', response);
        set(xhr, 'responseURL', xhr.demo.url.href);
        if (xhr.responseType === '' || xhr.responseType === 'text') {
          set(xhr, 'responseText', text);
        }
        ['readystatechange', 'load', 'loadend'].forEach(function (name) {
          xhr.dispatchEvent(new Event(name));
        });
      }, 150);
    }

    abort() {
      if (!this.demo) {
        super.abort();
      }
    }

    getResponseHeader(name) {
      if (!this.demo) {
        return super.getResponseHeader(name);
      }
      return name.toLowerCase() === 'content-type' ? this.demo.type : null;
    }

    getAllResponseHeaders() {
      return this.demo ? 'content-type: ' + this.demo.type + '\r\n' : super.getAllResponseHeaders();
    }
  }

  window.XMLHttpRequest = DemoRequest;
}());
