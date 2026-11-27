'use strict';
document.querySelectorAll('[data-autosubmit]').forEach(select => select.addEventListener('change', () => {
  if (select.value !== '') select.form.requestSubmit();
}));

document.querySelectorAll('[data-copy-target]').forEach(button => button.addEventListener('click', async () => {
  const field = document.getElementById(button.dataset.copyTarget);
  if (!field) return;
  try {
    if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(field.value);
    else { field.select(); if (!document.execCommand('copy')) return; }
    const label = button.textContent;
    button.textContent = 'Kopiert';
    setTimeout(() => { button.textContent = label; }, 2000);
  } catch { field.select(); }
}));

const lightbox = document.getElementById('actor-lightbox');
if (lightbox && typeof lightbox.showModal === 'function') {
  const image = document.getElementById('actor-lightbox-image');
  const caption = document.getElementById('actor-lightbox-caption');
  let trigger;
  document.addEventListener('click', event => {
    const link = event.target.closest('.actor-photo-link');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
    event.preventDefault();
    trigger = link;
    image.src = link.href;
    image.alt = link.dataset.actor;
    caption.textContent = link.dataset.actor;
    lightbox.showModal();
    document.body.classList.add('lightbox-open');
  });
  lightbox.querySelector('.lightbox-close').addEventListener('click', () => lightbox.close());
  lightbox.addEventListener('click', event => {
    if (event.target !== lightbox) return;
    const bounds = lightbox.getBoundingClientRect();
    if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) lightbox.close();
  });
  lightbox.addEventListener('close', () => {
    image.removeAttribute('src');
    document.body.classList.remove('lightbox-open');
    trigger?.focus({preventScroll: true});
  });
}

const scan = document.getElementById('history-scan');
if (scan) {
  const status = document.getElementById('scan-status');
  const progress = document.getElementById('scan-progress');
  const retry = document.getElementById('scan-retry');
  let offset = 0, found = 0, unmapped = 0, running = false;
  const text = (tag, value, cls = '') => {
    const element = document.createElement(tag);
    element.textContent = value;
    if (cls) element.className = cls;
    return element;
  };
  const card = credit => {
    const article = document.createElement('article');
    article.className = 'credit-card history-card';
    const work = document.createElement('div');
    work.className = 'credit-work';
    const artwork = document.createElement('a');
    artwork.className = 'credit-artwork';
    artwork.href = 'https://www.synchronkartei.de' + credit.path;
    artwork.target = '_blank'; artwork.rel = 'noreferrer';
    artwork.tabIndex = -1; artwork.setAttribute('aria-hidden', 'true');
    const poster = document.createElement('img');
    poster.className = 'work-poster';
    poster.src = credit.posterUrl || '/images/poster-placeholder.svg';
    poster.alt = '';
    poster.loading = 'lazy'; poster.decoding = 'async';
    poster.width = 140; poster.height = 210;
    const workDescription = document.createElement('div');
    workDescription.className = 'credit-heading';
    workDescription.append(text('span', `${credit.type === 'movie' ? 'Film' : 'Serie'}${credit.year ? ' · ' + credit.year : ''}`, 'tag mint'));
    const heading = document.createElement('h3');
    const link = text('a', credit.title);
    link.href = 'https://www.synchronkartei.de' + credit.path;
    link.target = '_blank'; link.rel = 'noreferrer';
    heading.append(link); workDescription.append(heading);
    const content = document.createElement('div');
    content.className = 'credit-content';
    content.append(workDescription);
    artwork.append(poster); work.append(artwork, content); article.append(work);
    const person = document.createElement('div');
    person.className = 'credit-person';
    const photo = document.createElement('img');
    photo.className = 'actor-portrait';
    photo.src = credit.actorPhotoUrl || '/images/placeholder.svg';
    photo.alt = '';
    photo.loading = 'lazy';
    photo.decoding = 'async';
    photo.width = 48; photo.height = 48;
    const description = document.createElement('div');
    description.append(text('p', credit.actor, 'credit-actor'), text('p', 'als ' + (credit.role || 'unbekannte Rolle'), 'credit-role'));
    const photoLink = document.createElement('a');
    photoLink.className = 'actor-photo-link';
    photoLink.href = photo.src;
    photoLink.dataset.actor = credit.actor;
    photoLink.setAttribute('aria-label', 'Foto von ' + credit.actor + ' vergrößern');
    photoLink.setAttribute('aria-haspopup', 'dialog');
    photoLink.target = '_blank'; photoLink.rel = 'noreferrer';
    photoLink.append(photo);
    person.append(photoLink, description);
    content.append(person);
    if (credit.episodes.length) content.append(text('p', credit.episodes.slice(0, 8).join(' · ') + (credit.episodes.length > 8 ? ` und ${credit.episodes.length - 8} weitere Folgen` : ''), 'credit-episodes'));
    const details = document.createElement('details');
    details.append(text('summary', 'Besetzungsangabe'), text('p', credit.note, 'small muted'));
    content.append(details);
    return article;
  };
  async function run() {
    if (running) return;
    running = true; retry.hidden = true;
    try {
      for (;;) {
        const response = await fetch(scan.dataset.endpoint + '?offset=' + offset, {headers: {'Accept': 'application/json'}});
        const data = await response.json();
        if (response.status === 429 && data.retryAfter > 0) {
          const resumeAt = Date.now() + data.retryAfter * 1000;
          while (Date.now() < resumeAt) {
            status.textContent = `Wikidata-Pause · Weiter in ${Math.ceil((resumeAt - Date.now()) / 1000)} Sekunden · ${offset} Rollen abgeglichen`;
            await new Promise(resolve => setTimeout(resolve, Math.min(1000, Math.max(1, resumeAt - Date.now()))));
          }
          continue;
        }
        if (!response.ok) throw new Error(data.error || 'Der Abgleich ist momentan nicht verfügbar.');
        data.credits.forEach((credit, index) => {
          if (credit.status === 'seen') { document.getElementById('history-results').append(card(credit)); found++; }
          if (credit.status === 'series') { document.getElementById('series-section').hidden = false; document.getElementById('series-results').append(card(credit)); }
          if (credit.status === 'unmapped') unmapped++;
          const visible = document.querySelector(`[data-credit-index="${offset + index}"]`);
          if (visible) {
            visible.hidden = credit.status === 'seen' || credit.status === 'series';
            const label = visible.querySelector('.credit-status');
            label.textContent = {seen: 'Aus deiner Historie', series: 'Serie gesehen – Folge nicht bestätigt', unseen: 'Kein Treffer in deiner Historie', unmapped: 'Noch nicht mit Trakt zugeordnet'}[credit.status];
            const poster = visible.querySelector('.work-poster');
            if (poster && credit.posterUrl && poster.getAttribute('src') !== credit.posterUrl) poster.src = credit.posterUrl;
            const contribution = visible.querySelector('.wikidata-contribute');
            if (contribution) { contribution.hidden = credit.status !== 'unmapped'; contribution.href = credit.wikidataUrl; }
            const trakt = visible.querySelector('.trakt-track');
            if (trakt) { trakt.hidden = credit.status !== 'unseen' || !credit.traktUrl; if (credit.traktUrl) trakt.href = credit.traktUrl; }
          }
        });
        offset = data.next; progress.max = Math.max(1, data.total); progress.value = offset;
        status.textContent = `${offset} von ${data.total} Sprechrollen abgeglichen · ${found} bestätigte Treffer`;
        if (offset >= data.total) {
          status.textContent = `Abgleich abgeschlossen · ${found} bestätigte Treffer${unmapped ? ` · ${unmapped} Rollen ohne eindeutige Trakt-Zuordnung` : ''}`;
          document.getElementById('history-empty').hidden = found > 0;
          break;
        }
        await new Promise(resolve => setTimeout(resolve, 300));
      }
    } catch (error) {
      status.textContent = error instanceof SyntaxError ? 'Die Sitzung ist möglicherweise abgelaufen. Bitte erneut anmelden.' : error.message;
      retry.hidden = false;
    } finally { running = false; }
  }
  retry.addEventListener('click', run);
  run();
}
