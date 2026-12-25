/* Authenticated, serial, resumable import batches. */
(() => {
    'use strict';
    const $ = (id) => document.getElementById(`ateliertheme-dpi-${id}`);
    if (!$('app')) return;
    let job = null,
        running = false,
        inspected = false,
        cancelling = false;
    const text = (id, value) => {
        if ($(id).textContent !== String(value)) $(id).textContent = value;
    };
    async function request(action, values = {}) {
        const body = new FormData();
        body.append('action', `ateliertheme_dpi_${action}`);
        body.append('nonce', ATELIERTHEME_DPI.nonce);
        Object.entries(values).forEach(([key, value]) => body.append(key, value));
        const response = await fetch(ATELIERTHEME_DPI.ajax, {
            method: 'POST',
            credentials: 'same-origin',
            body
        });
        let result;
        try {
            result = await response.json();
        } catch (_) {
            throw new Error(ATELIERTHEME_DPI.strings.connection);
        }
        if (!response.ok || !result.success)
            throw new Error(result.data?.message || ATELIERTHEME_DPI.strings.connection);
        return result.data;
    }
    function busy(value) {
        running = value;
        $('cancel').disabled = false;
        const pending = job && ['running', 'error'].includes(job.status);
        ['source', 'file', 'upload', 'settings'].forEach((id) => {
            $(id).disabled = value || pending;
        });
        $('home').disabled = value || pending;
        $('demos')
            .querySelectorAll('input')
            .forEach((input) => {
                input.disabled = value || pending;
            });
        $('start').disabled =
            value || !inspected || (job && ['running', 'error'].includes(job.status));
        $('resume').hidden = value || !job || !['running', 'error'].includes(job.status);
        $('cancel').hidden = !job || !['running', 'error'].includes(job.status);
    }
    function display(data) {
        job = data;
        if (!job) return;
        $('progress').max = job.total;
        $('progress').value = job.cursor;
        text(
            'detail',
            `${job.name} · ${job.cursor} / ${job.total} · ${ATELIERTHEME_DPI.strings.stages[job.stage] || job.stage} · ${job.created} ${ATELIERTHEME_DPI.strings.created} · ${job.reused} ${ATELIERTHEME_DPI.strings.reused}`
        );
        $('log').replaceChildren(
            ...(job.log || []).map((line) => {
                const li = document.createElement('li');
                li.textContent = line.replace(
                    /^([^·]+) · /,
                    (_, stage) => `${ATELIERTHEME_DPI.strings.stages[stage.trim()] || stage} · `
                );
                return li;
            })
        );
        text(
            'message',
            job.status === 'complete'
                ? ATELIERTHEME_DPI.strings.complete
                : job.status === 'error'
                  ? `${ATELIERTHEME_DPI.strings.error} ${job.error}`
                  : job.status === 'cancelled'
                    ? ATELIERTHEME_DPI.strings.cancelled
                    : ATELIERTHEME_DPI.strings.working
        );
        $('visit').hidden = job.status !== 'complete';
        $('report').hidden = false;
    }
    let previewTrigger = null;
    function syncSelection() {
        $('demos')
            .querySelectorAll('.ateliertheme-dpi-demo-card')
            .forEach((card) => {
                const input = card.querySelector('input');
                input.checked = input.value === $('home').value;
                card.classList.toggle('is-selected', input.checked);
                card.querySelector('.ateliertheme-dpi-demo-state').textContent = input.checked
                    ? ATELIERTHEME_DPI.strings.selected
                    : ATELIERTHEME_DPI.strings.select;
            });
    }
    function renderCards(data) {
        $('demos').replaceChildren();
        const homes = Object.entries(data.homepages).sort(([a, labelA], [b, labelB]) =>
            (data.previews?.[a]?.title || labelA).localeCompare(
                data.previews?.[b]?.title || labelB,
                undefined,
                { numeric: true }
            )
        );
        if (!job?.home && homes.length) $('home').value = homes[0][0];
        $('showcase').hidden = !homes.length;
        text('layout-count', `${homes.length} ${ATELIERTHEME_DPI.strings.layouts}`);
        homes.forEach(([key, label], index) => {
            const details = data.previews?.[key] || {};
            const title = details.title || label;
            const card = document.createElement('article');
            card.className = 'ateliertheme-dpi-demo-card';
            const media = document.createElement('div');
            media.className = 'ateliertheme-dpi-demo-media';
            const placeholder = document.createElement('span');
            placeholder.className = 'ateliertheme-dpi-preview-placeholder';
            placeholder.textContent = ATELIERTHEME_DPI.strings.noPreview;
            media.append(placeholder);
            const preview = document.createElement('button');
            preview.type = 'button';
            preview.className = 'ateliertheme-dpi-demo-preview';
            preview.textContent = ATELIERTHEME_DPI.strings.preview;
            preview.setAttribute('aria-label', `${ATELIERTHEME_DPI.strings.preview}: ${title}`);
            preview.disabled = true;
            let imageUrl = '';
            try {
                const url = new URL(details.image);
                if (url.origin === window.location.origin && ['https:', 'http:'].includes(url.protocol)) {
                    imageUrl = url.href;
                }
            } catch (_) {
                // Themes without screenshots retain usable text-only layout cards.
            }
            if (imageUrl) {
                const image = document.createElement('img');
                image.alt = '';
                image.loading = index < 3 ? 'eager' : 'lazy';
                image.width = 1265;
                image.height = 712;
                image.addEventListener('error', () => {
                    image.hidden = true;
                    placeholder.hidden = false;
                    preview.disabled = true;
                });
                image.src = imageUrl;
                placeholder.hidden = true;
                media.append(image);
                preview.disabled = false;
                preview.addEventListener('click', () => {
                    previewTrigger = preview;
                    text('preview-title', title);
                    $('preview-image').src = imageUrl;
                    $('preview-image').alt = title;
                    $('preview').showModal();
                    $('preview-close').focus();
                });
            }
            const body = document.createElement('div');
            body.className = 'ateliertheme-dpi-demo-body';
            const tag = document.createElement('span');
            tag.className = 'ateliertheme-dpi-demo-tag';
            tag.textContent = details.tag || String(index + 1).padStart(2, '0');
            const heading = document.createElement('h3');
            heading.textContent = title;
            const description = document.createElement('p');
            description.textContent = details.description || label;
            body.append(tag, heading, description);
            const choice = document.createElement('label');
            choice.className = 'ateliertheme-dpi-demo-choice';
            const radio = document.createElement('input');
            radio.type = 'radio';
            radio.name = 'ateliertheme-dpi-demo-layout';
            radio.value = key;
            radio.setAttribute('aria-label', `${ATELIERTHEME_DPI.strings.select}: ${title}`);
            radio.addEventListener('change', () => {
                $('home').value = key;
                syncSelection();
            });
            const state = document.createElement('span');
            state.className = 'ateliertheme-dpi-demo-state';
            choice.append(radio, state);
            const footer = document.createElement('div');
            footer.className = 'ateliertheme-dpi-demo-footer';
            footer.append(choice, preview);
            card.append(media, body, footer);
            $('demos').append(card);
        });
        syncSelection();
    }
    $('preview-close').addEventListener('click', () => $('preview').close());
    $('preview').addEventListener('click', (event) => {
        if (event.target === $('preview')) $('preview').close();
    });
    $('preview').addEventListener('close', () => previewTrigger?.focus());
    $('home').addEventListener('change', syncSelection);
    function showPackage(data) {
        $('package').hidden = false;
        text('name', data.name);
        text('description', data.description);
        $('counts').replaceChildren(
            ...Object.entries(data.counts).flatMap(([key, count]) => {
                const dt = document.createElement('dt');
                dt.textContent = ATELIERTHEME_DPI.strings.labels[key] || key;
                const dd = document.createElement('dd');
                dd.textContent = count;
                return [dt, dd];
            })
        );
        $('requirements').replaceChildren(
            ...data.errors.map((error) => {
                const li = document.createElement('li');
                li.textContent = error;
                return li;
            })
        );
        $('home').replaceChildren(
            ...Object.entries(data.homepages).map(([key, label]) => new Option(label, key))
        );
        if (job?.home && [...$('home').options].some((option) => option.value === job.home)) {
            $('home').value = job.home;
        }
        renderCards(data);
        inspected = !data.errors.length;
        busy(false);
        text('package-message', inspected ? ATELIERTHEME_DPI.strings.ready : ATELIERTHEME_DPI.strings.requirements);
        $('requirements-wrap').hidden = !data.errors.length;
        text('requirements-summary', `${data.errors.length} ${ATELIERTHEME_DPI.strings.requirementsLabel}`);
    }
    async function inspect() {
        inspected = false;
        $('start').disabled = true;
        $('showcase').hidden = true;
        $('package').hidden = true;
        $('demos').replaceChildren();
        if (!$('source').value) {
            text('package-message', ATELIERTHEME_DPI.strings.empty);
            return;
        }
        busy(true);
        text('package-message', ATELIERTHEME_DPI.strings.inspect);
        try {
            showPackage(await request('inspect', { source: $('source').value }));
        } catch (e) {
            text('package-message', e.message);
        } finally {
            busy(false);
        }
    }
    async function run() {
        busy(true);
        cancelling = false;
        text('message', ATELIERTHEME_DPI.strings.working);
        try {
            while (job && ['running', 'error'].includes(job.status) && !cancelling) {
                const data = await request('batch', { id: job.id });
                display(data);
                if (data.status === 'error') break;
            }
        } catch (e) {
            text('message', e.message);
        } finally {
            busy(false);
        }
        if (cancelling && job) {
            busy(true);
            try {
                display(await request('cancel', { id: job.id }));
            } catch (e) {
                text('message', e.message);
            } finally {
                busy(false);
            }
        }
    }
    $('source').addEventListener('change', inspect);
    $('settings').addEventListener('change', () => busy(running));
    $('upload').addEventListener('click', async () => {
        if (!$('file').files[0]) {
            text('package-message', ATELIERTHEME_DPI.strings.empty);
            return;
        }
        busy(true);
        inspected = false;
        text('package-message', ATELIERTHEME_DPI.strings.inspect);
        try {
            const data = await request('upload', { package: $('file').files[0] });
            if (![...$('source').options].some((o) => o.value === 'uploaded'))
                $('source').add(new Option(ATELIERTHEME_DPI.strings.uploaded, 'uploaded'));
            $('source').value = 'uploaded';
            showPackage(data);
        } catch (e) {
            text('package-message', e.message);
        } finally {
            busy(false);
        }
    });
    $('start').addEventListener('click', async () => {
        busy(true);
        text('message', ATELIERTHEME_DPI.strings.working);
        try {
            display(
                await request('start', {
                    source: $('source').value,
                    settings: $('settings').checked ? '1' : '',
                    home: $('home').value
                })
            );
            await run();
        } catch (e) {
            text('message', e.message);
            busy(false);
        }
    });
    $('resume').addEventListener('click', run);
    $('cancel').addEventListener('click', async () => {
        if (running) {
            cancelling = true;
            $('cancel').disabled = true;
            return;
        }
        try {
            display(await request('cancel', { id: job.id }));
        } catch (e) {
            text('message', e.message);
        } finally {
            busy(false);
        }
    });
    $('report').addEventListener('click', () => {
        if (!job) return;
        const url = URL.createObjectURL(
            new Blob([JSON.stringify(job, null, 2)], { type: 'application/json' })
        );
        const link = document.createElement('a');
        link.href = url;
        link.download = 'ateliertheme-demo-package-import-report.json';
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    busy(true);
    request('status')
        .then((data) => {
            display(data);
            busy(false);
            if (data?.status === 'running') text('message', ATELIERTHEME_DPI.strings.paused);
            if (data && ['running', 'error'].includes(data.status))
                $('settings').checked = !!data.settings;
            if ($('source').options.length > 1) {
                $('source').selectedIndex = 1;
                inspect();
            }
        })
        .catch((e) => {
            text('message', e.message);
            busy(false);
        });
})();
