// Following what happens on the server, for components that show it as it goes (a Progress, a
// live Timeline): a URL asked every few seconds, or a stream of Server-Sent Events. Each
// returns a function that stops it.

// The endpoint may miss an answer or two (a busy server); after this many in a row it is lost.
const MISSES = 3;

// Asks url every refresh seconds, each time after the last answer, while element is on the
// page. While the page is hidden (another tab, a minimized window), it waits, and asks at once
// when the page is shown again: a page nobody looks at does not keep the server busy.
// receive(answer) gets each JSON answer; lose(error) is called once it is lost.
export function poll(element, url, refresh, { receive, lose }) {
  let timer = null;
  let misses = 0;
  let active = true;
  const shown = () => {
    if (active && !document.hidden) {
      document.removeEventListener('visibilitychange', shown);
      ask();
    }
  };
  const ask = async () => {
    if (!element.isConnected) {
      active = false;
      return;
    }
    if (document.hidden) {
      document.addEventListener('visibilitychange', shown);
      return;
    }
    try {
      const response = await fetch(url, {
        headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store',
      });
      if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
      }
      const payload = await response.json();
      misses = 0;
      if (active) {
        await receive(payload);
      }
    } catch (error) {
      misses += 1;
      if (active && misses >= MISSES) {
        active = false;
        lose(error);
      }
    }
    if (active) {
      timer = setTimeout(ask, refresh * 1000);
    }
  };
  ask();
  return () => {
    active = false;
    clearTimeout(timer);
    document.removeEventListener('visibilitychange', shown);
  };
}

// Listens to url's events; the browser connects again by itself after a short break.
// receive(data) gets each message's JSON; lose(error) is called once the stream is closed.
export function listen(element, url, { receive, lose }) {
  const source = new EventSource(url);
  source.addEventListener('message', (event) => {
    let data;
    try {
      data = JSON.parse(event.data);
    } catch (error) {
      console.error(`Caelrik: an event of #${element.id} is not JSON`, error);
      return;
    }
    receive(data);
  });
  source.addEventListener('error', () => {
    if (source.readyState === EventSource.CLOSED) {
      lose(new Error('The event stream closed.'));
    }
  });
  return () => source.close();
}
