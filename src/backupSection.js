/*
 * @copyright 2026 HerbertHorst
 *
 * @license GNU AGPL version 3 or any later version
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

/**
 * The backup of the own account in the personal settings: the automatic
 * backup, "Export now", the import of a backup, and the lists of what the
 * app could not decide itself.
 *
 * It is a section of its own next to the persons, which are drawn again and
 * again from a template: this one keeps its state.
 */

import { showError, showInfo, showSuccess } from '@nextcloud/dialogs';

import { ask, el, option, paragraph } from './settingsDialogs.js';

/** The event the page sends when something changed the names or the analysis */
export const CHANGED = 'facerecognition:changed';

/** The event this section sends when it changed names */
export const NAMES_CHANGED = 'facerecognition:names-changed';

/** How often the page looks again while an import waits for the background job */
const POLL_EVERY = 30 * 1000;

const STATES = ['conflict', 'review', 'not_found', 'unusable', 'waiting'];

function url(path) {
    return OC.generateUrl('apps/facerecognition' + path);
}

async function call(path, method, body) {
    const response = await fetch(url(path), {
        method: method || 'GET',
        headers: {
            'Content-Type': 'application/json',
            'OCS-APIRequest': 'true',
            'requesttoken': OC.requestToken,
        },
        credentials: 'same-origin',
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });
    let data = null;
    try {
        data = await response.json();
    } catch (e) {
        data = null;
    }
    if (!response.ok) {
        const error = new Error((data && data.message) || ('Request failed: ' + response.status));
        error.status = response.status;
        throw error;
    }
    return data;
}

function formatTime(seconds) {
    try {
        return new Intl.DateTimeFormat(document.documentElement.lang || undefined, {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(new Date(seconds * 1000));
    } catch (e) {
        return new Date(seconds * 1000).toLocaleString();
    }
}

function fileName(path) {
    return (path || '').split('/').pop();
}

function button(label, kind, onClick) {
    const node = el('button', { type: 'button', class: kind || '', text: label });
    node.addEventListener('click', onClick);
    return node;
}

/**
 * What a decision says, for the user: of the backup, or of the face now.
 */
function describeDecision(decision, person, hidden) {
    switch (decision) {
    case 'detached':
        return t('facerecognition', 'taken out of a person');
    case 'hidden':
        return person
            ? t('facerecognition', '{person}, hidden', { person: person })
            : t('facerecognition', 'hidden');
    case 'manual':
        if (hidden) return t('facerecognition', 'ignored on its own');
        return person
            ? t('facerecognition', '{person}, set by hand', { person: person })
            : t('facerecognition', 'marked by hand, without a name');
    default:
        return person || t('facerecognition', 'no name');
    }
}

function stateTitle(state, count) {
    switch (state) {
    case 'conflict':
        return n('facerecognition', '%n conflict', '%n conflicts', count);
    case 'review':
        return n('facerecognition', '%n assignment to look at', '%n assignments to look at', count);
    case 'not_found':
        return n('facerecognition', '%n face not found again', '%n faces not found again', count);
    case 'unusable':
        return n('facerecognition', '%n assignment that never fits', '%n assignments that never fit', count);
    default:
        return n('facerecognition', '%n assignment waits for its photo', '%n assignments wait for their photos', count);
    }
}

function stateHint(state) {
    switch (state) {
    case 'conflict':
        return t('facerecognition', 'The face has another assignment by now. What you decided after the backup stays, unless you take the backup.');
    case 'review':
        return t('facerecognition', 'The photo changed, or it is not certain which face is meant. Only you can tell.');
    case 'not_found':
        return t('facerecognition', 'The analysis finds no face at the place. You can take the frame of the backup as a marking.');
    case 'unusable':
        return t('facerecognition', 'The photo has other dimensions now, it was cropped or scaled. These assignments are never used.');
    default:
        return t('facerecognition', 'They are applied as soon as their photo is analyzed, or is back.');
    }
}

function reasonText(reason) {
    switch (reason) {
    case 'changed':
        return t('facerecognition', 'The file changed since the backup.');
    case 'layout':
        return t('facerecognition', 'It is not certain the photo was turned the same way.');
    case 'several':
        return t('facerecognition', 'Several faces are at the place.');
    default:
        return t('facerecognition', 'Nothing is known about what the photo was like.');
    }
}

/**
 * The photo of an entry, with the frame of the backup and the faces that are
 * there now.
 */
const PHOTO_SIZE = 280;

function photoOf(entry) {
    const photo = el('div', { class: 'fr-wl-photo' });
    if (!entry.preview) {
        photo.appendChild(el('div', { class: 'fr-wl-nophoto icon-picture', title: t('facerecognition', 'The photo is not there') }));
        return photo;
    }
    const frame = el('div', { class: 'fr-wl-frame' });
    const image = el('img', { src: entry.preview, alt: entry.name || '', loading: 'lazy' });
    // A small photo is enlarged to the size of the frame, else the frames
    // on its faces are hard to tell apart.
    image.addEventListener('load', () => {
        const scale = Math.min(PHOTO_SIZE / image.naturalWidth, PHOTO_SIZE / image.naturalHeight);
        image.style.width = Math.round(image.naturalWidth * scale) + 'px';
        image.style.height = Math.round(image.naturalHeight * scale) + 'px';
    });
    frame.appendChild(image);

    const place = (box, kind, label) => {
        if (!box) return;
        const node = el('div', { class: 'fr-wl-box ' + kind, title: label });
        node.style.left = (box.left * 100) + '%';
        node.style.top = (box.top * 100) + '%';
        node.style.width = (box.width * 100) + '%';
        node.style.height = (box.height * 100) + '%';
        if (label) node.appendChild(el('span', { text: label }));
        frame.appendChild(node);
    };
    const numbered = entry.candidates.length > 1;
    entry.candidates.forEach((candidate, index) => {
        place(candidate.box, 'fr-wl-box-face', numbered ? String(index + 1) : '');
    });
    place(entry.box, 'fr-wl-box-backup', '');
    photo.appendChild(frame);

    // Says which frame is which: the colours alone do not.
    const legend = el('p', { class: 'fr-wl-legend' });
    if (entry.box) {
        legend.appendChild(el('span', { class: 'fr-wl-key fr-wl-key-backup', text: t('facerecognition', 'Place in the backup') }));
    }
    if (entry.candidates.length > 0) {
        legend.appendChild(el('span', { class: 'fr-wl-key fr-wl-key-face', text: numbered
            ? t('facerecognition', 'Faces found now')
            : t('facerecognition', 'Face found now') }));
    }
    if (legend.childNodes.length > 0) photo.appendChild(legend);
    return photo;
}

/**
 * The section.
 */
export class BackupSection {

    constructor(container) {
        this.container = container;
        this.status = null;
        this.timer = null;
        document.addEventListener(CHANGED, () => this.load());
    }

    async load() {
        try {
            this.status = await call('/backup');
        } catch (e) {
            this.status = null;
        }
        this.render();
        this.poll();
    }

    poll() {
        clearTimeout(this.timer);
        const running = this.status && this.status.waitlist && this.status.waitlist.new > 0;
        if (running) {
            this.timer = setTimeout(() => {
                if (document.visibilityState === 'visible') {
                    this.load();
                } else {
                    this.poll();
                }
            }, POLL_EVERY);
        }
    }

    render() {
        const root = this.container;
        root.textContent = '';
        root.appendChild(el('h2', { text: t('facerecognition', 'Backup of the names') }));

        const status = this.status;
        if (status === null) {
            root.appendChild(paragraph(t('facerecognition', 'The backup cannot be shown right now.'), 'settings-hint'));
            return;
        }
        if (!status.enabled) {
            root.appendChild(paragraph(t('facerecognition', 'Switch the analysis on to import a backup.'), 'settings-hint'));
            return;
        }

        root.appendChild(paragraph(t('facerecognition', 'A backup is a file with all the names and assignments of your account, in the folder "{folder}" of your files. With it you get the names back, after a new installation too.', { folder: status.folder }), 'settings-hint'));

        // The automatic backup.
        const auto = el('input', { type: 'checkbox', class: 'checkbox', id: 'fr-auto-backup' });
        auto.checked = status.autoBackup;
        auto.addEventListener('change', async () => {
            try {
                await call('/backup/auto', 'PUT', { enabled: auto.checked });
                status.autoBackup = auto.checked;
            } catch (e) {
                auto.checked = !auto.checked;
                showError(t('facerecognition', 'The setting could not be saved.'));
            }
        });
        root.appendChild(el('div', { class: 'fr-backup-auto' }, [
            auto,
            el('label', { for: 'fr-auto-backup', text: t('facerecognition', 'Back up every night, when something changed') }),
            paragraph(t('facerecognition', 'The last seven automatic backups are kept, older ones are deleted.'), 'settings-hint'),
        ]));

        // The last backup.
        if (status.last && status.last.url) {
            root.appendChild(el('p', { class: 'fr-backup-last' }, [
                document.createTextNode(t('facerecognition', 'Last backup:') + ' '),
                el('a', { href: status.last.url, text: fileName(status.last.path) }),
                document.createTextNode(', ' + formatTime(status.last.time)),
            ]));
        } else if (status.last) {
            root.appendChild(paragraph(t('facerecognition', 'The last backup, {file} of {date}, is no longer in your files.', {
                file: fileName(status.last.path),
                date: formatTime(status.last.time),
            }), 'fr-backup-last'));
        } else {
            root.appendChild(paragraph(t('facerecognition', 'No backup yet.'), 'fr-backup-last'));
        }

        const exportButton = button(t('facerecognition', 'Export now'), '', () => this.exportNow(exportButton));
        const importButton = button(t('facerecognition', 'Import …'), '', () => this.importDialog());
        root.appendChild(el('div', { class: 'fr-backup-actions' }, [exportButton, importButton]));

        this.renderImport(root);
        this.renderWaitlist(root);
    }

    renderImport(root) {
        const status = this.status;
        if (status.transfer) {
            root.appendChild(el('p', { class: 'fr-backup-import' }, [
                el('span', { class: 'icon-loading-small' }),
                document.createTextNode(t('facerecognition', 'The names from the previous model are being carried over: {analyzed} of {total} photos are analyzed with the new model.', {
                    analyzed: status.transfer.analyzed,
                    total: status.transfer.total,
                })),
            ]));
            return;
        }
        if (status.waitlist.new > 0) {
            root.appendChild(el('p', { class: 'fr-backup-import' }, [
                el('span', { class: 'icon-loading-small' }),
                document.createTextNode(' ' + n('facerecognition',
                    'An import waits for the background job: %n assignment is applied on its next run.',
                    'An import waits for the background job: %n assignments are applied on its next run.',
                    status.waitlist.new)),
            ]));
            return;
        }
        const last = status.import;
        if (!last || !last.finished_at) return;
        const parts = [
            n('facerecognition', '%n applied', '%n applied', last.applied),
            n('facerecognition', '%n were there already', '%n were there already', last.already),
        ];
        if (last.skipped > 0) {
            parts.push(n('facerecognition', '%n left out', '%n left out', last.skipped));
        }
        const title = last.model
            ? t('facerecognition', 'Carried over from the previous model on {date}:', { date: formatTime(last.created_at) })
            : t('facerecognition', 'Import of {file} on {date}:', { file: fileName(last.source), date: formatTime(last.created_at) });
        root.appendChild(paragraph(title + ' ' + parts.join(', ') + '.', 'fr-backup-import'));
    }

    renderWaitlist(root) {
        const status = this.status;
        const counts = status.waitlist;
        const states = STATES.filter((state) => counts[state] > 0);
        if (states.length === 0) return;

        const block = el('div', { class: 'fr-waitlist' }, [
            el('h3', { text: t('facerecognition', 'What is still open') }),
        ]);
        states.forEach((state) => {
            const row = el('div', { class: 'fr-waitlist-row' }, [
                el('div', { class: 'fr-waitlist-text' }, [
                    el('strong', { text: stateTitle(state, counts[state]) }),
                    el('span', { class: 'settings-hint', text: stateHint(state) }),
                ]),
                button(t('facerecognition', 'Show'), '', () => this.listDialog(state, false)),
            ]);
            block.appendChild(row);
        });

        if (status.old > 0) {
            block.appendChild(el('div', { class: 'fr-waitlist-row fr-waitlist-old' }, [
                el('div', { class: 'fr-waitlist-text' }, [
                    el('strong', {
                        text: n('facerecognition',
                            '%n assignment has waited for more than 30 days.',
                            '%n assignments have waited for more than 30 days.', status.old),
                    }),
                    el('span', { class: 'settings-hint', text: t('facerecognition', 'Their photos are not there, or are not analyzed. Keep them if the photos come back, and you are not asked again.') }),
                ]),
                button(t('facerecognition', 'Show'), '', () => this.listDialog('waiting', true)),
                button(t('facerecognition', 'Keep'), '', () => this.old(true)),
                button(t('facerecognition', 'Discard'), '', () => this.old(false)),
            ]));
        }
        root.appendChild(block);
    }

    async exportNow(node) {
        node.disabled = true;
        try {
            const result = await call('/backup/export', 'POST');
            showSuccess(n('facerecognition', 'Backup written: {file}, with %n assignment', 'Backup written: {file}, with %n assignments',
                result.entries, { file: fileName(result.path) }));
        } catch (e) {
            showError(t('facerecognition', 'The backup could not be written.'));
        }
        node.disabled = false;
        this.load();
    }

    async old(keep) {
        if (!keep) {
            const sure = await ask(t('facerecognition', 'Discard what waits for long?'), [
                paragraph(n('facerecognition',
                    'The assignment that has waited for more than 30 days is discarded. If its photo comes back, it has no name.',
                    'The %n assignments that have waited for more than 30 days are discarded. If their photos come back, they have no names.',
                    this.status.old)),
                paragraph(t('facerecognition', 'A backup file still holds them.'), 'fr-dialog-note'),
            ], [
                { label: t('facerecognition', 'Cancel'), value: null, kind: 'primary' },
                { label: t('facerecognition', 'Discard'), value: true },
            ]);
            if (sure !== true) return;
        }
        try {
            await call('/waitlist/old', 'POST', { keep: keep });
        } catch (e) {
            showError(t('facerecognition', 'That did not work.'));
        }
        this.load();
    }

    // --- The import ------------------------------------------------------

    importDialog() {
        const start = this.status && this.status.last ? '/' + this.status.folder : undefined;
        OC.dialogs.filepicker(
            t('facerecognition', 'Choose a backup'),
            // Not awaited: the picker stays open until its callback is done.
            (path) => { this.preview(path); },
            false,
            ['application/json'],
            true,
            OC.dialogs.FILEPICKER_TYPE_CHOOSE,
            start,
        );
    }

    async preview(path) {
        let preview;
        try {
            preview = await call('/import/preview', 'POST', { path: path });
        } catch (e) {
            showError(t('facerecognition', 'This file is not a backup of the names: {error}', { error: e.message }));
            return;
        }
        if (preview.entries === 0) {
            showInfo(t('facerecognition', 'The backup holds no assignments.'));
            return;
        }
        const answer = await this.askImport(preview);
        if (answer === null) return;
        try {
            await call('/import', 'POST', { path: path, scope: answer.scope, persons: answer.persons });
        } catch (e) {
            showError(t('facerecognition', 'The backup could not be imported: {error}', { error: e.message }));
            return;
        }
        showSuccess(t('facerecognition', 'The backup is imported. Its assignments are applied on the next run of the background job, the others as soon as their photos are analyzed.'));
        this.load();
    }

    askImport(preview) {
        const body = [];
        body.push(paragraph(n('facerecognition',
            'Backup of {date} with %n assignment.',
            'Backup of {date} with %n assignments.',
            preview.entries, { date: preview.created ? formatTime(Date.parse(preview.created) / 1000) : '?' })));
        if (!preview.sameServer) {
            body.push(paragraph(t('facerecognition', 'It comes from another server: the photos are looked for by their path.'), 'fr-dialog-note'));
        }
        if (preview.user && preview.user !== OC.getCurrentUser().uid) {
            body.push(paragraph(t('facerecognition', 'It comes from the account {user}.', { user: preview.user }), 'fr-dialog-note'));
        }
        if (preview.invalid > 0) {
            body.push(paragraph(n('facerecognition', '%n entry makes no sense and is left out.', '%n entries make no sense and are left out.', preview.invalid), 'fr-dialog-note'));
        }

        const fit = (scope) => {
            const f = preview.fit[scope];
            return [
                n('facerecognition', '%n can be applied now', '%n can be applied now', f.ready),
                n('facerecognition', '%n wait for their photo', '%n wait for their photos', f.waiting),
                n('facerecognition', '%n to look at', '%n to look at', f.review),
                n('facerecognition', '%n never fit', '%n never fit', f.unusable),
            ].join(', ') + '.';
        };
        body.push(option('fr-import-scope', 'all',
            n('facerecognition', 'All assignments (%n)', 'All assignments (%n)', preview.entries),
            fit('all'), true));
        body.push(option('fr-import-scope', 'manual',
            n('facerecognition', 'Only those set by hand (%n)', 'Only those set by hand (%n)', preview.manual),
            t('facerecognition', 'Faces you assigned, marked or took out of a person yourself.') + ' ' + fit('manual'),
            false));
        body.push(paragraph(t('facerecognition', 'Whether a face is at the place is only seen when it is applied: the numbers are an estimate.'), 'fr-dialog-note'));

        if (preview.persons.length > 0) {
            body.push(el('h4', { class: 'fr-import-persons-title', text: t('facerecognition', 'Persons') }));
            body.push(paragraph(t('facerecognition', 'A person with the name of one of yours becomes that person. You can type another name, or leave a person out.'), 'fr-dialog-note'));
            const listId = 'fr-import-known';
            const known = el('datalist', { id: listId }, preview.known.map((name) => el('option', { value: name })));
            const table = el('div', { class: 'fr-import-persons' }, [known]);
            preview.persons.forEach((person, index) => {
                const take = el('input', { type: 'checkbox', class: 'checkbox', id: 'fr-import-take-' + index, 'data-name': person.name });
                take.checked = true;
                const name = el('input', { type: 'text', list: listId, value: person.name, 'data-name': person.name, 'aria-label': t('facerecognition', 'Name of {person}', { person: person.name }) });
                const label = el('label', { for: 'fr-import-take-' + index, text: person.name });
                const count = el('span', { class: 'fr-import-count', text: n('facerecognition', '%n assignment', '%n assignments', person.entries) });
                const exists = el('span', { class: 'fr-import-exists' });
                const follow = () => {
                    const target = name.value.trim();
                    const isKnown = preview.known.includes(target) || (target === person.name && person.exists);
                    exists.textContent = !take.checked ? t('facerecognition', 'left out')
                        : isKnown ? t('facerecognition', 'existing person') : t('facerecognition', 'new person');
                    name.disabled = !take.checked;
                };
                take.addEventListener('change', follow);
                name.addEventListener('input', follow);
                follow();
                table.appendChild(el('div', { class: 'fr-import-person' }, [take, label, count, name, exists]));
            });
            body.push(table);
        }
        body.push(paragraph(t('facerecognition', 'What you decided after the backup stays: the backup only fills the gaps.'), 'fr-dialog-note'));

        return ask(t('facerecognition', 'Import a backup'), body, [
            { label: t('facerecognition', 'Cancel'), value: null },
            {
                label: t('facerecognition', 'Import'),
                kind: 'primary',
                value: (dialog) => {
                    const scope = dialog.querySelector('input[name="fr-import-scope"]:checked');
                    const persons = {};
                    dialog.querySelectorAll('.fr-import-person').forEach((row) => {
                        const take = row.querySelector('input[type="checkbox"]');
                        const name = row.querySelector('input[type="text"]');
                        const original = take.getAttribute('data-name');
                        if (!take.checked) {
                            persons[original] = { skip: true };
                        } else if (name.value.trim() !== '' && name.value.trim() !== original) {
                            persons[original] = { to: name.value.trim() };
                        }
                    });
                    return { scope: scope ? scope.value : 'all', persons: persons };
                },
            },
        ], { class: 'fr-import-dialog' });
    }

    // --- The lists ---------------------------------------------------------

    /**
     * The entries of one state, a page at a time, to decide one by one or
     * all at once.
     */
    listDialog(state, old) {
        const list = el('div', { class: 'fr-wl-list' });
        const more = button(t('facerecognition', 'Show more'), '', () => loadMore());
        more.hidden = true;
        const hint = paragraph(old
            ? t('facerecognition', 'These have waited for more than 30 days: their photos are not there, or are not analyzed.')
            : stateHint(state), 'fr-dialog-note');
        const bulk = el('div', { class: 'fr-wl-bulk' });
        const body = [hint, bulk, list, el('div', { class: 'fr-wl-more' }, [more])];

        let total = 0;
        let changed = false;
        const shown = () => list.querySelectorAll('.fr-wl-entry').length;
        const titleOf = () => old
            ? n('facerecognition', '%n assignment has waited for more than 30 days', '%n assignments have waited for more than 30 days', total)
            : stateTitle(state, total);

        const dialogPromise = ask(titleOf(), body, [
            { label: t('facerecognition', 'Close'), value: true, kind: 'primary' },
        ], { class: 'fr-wl-dialog' });
        const dialog = list.closest('dialog');
        const setTitle = () => {
            const title = dialog && dialog.querySelector('.fr-dialog-title');
            if (title) title.textContent = titleOf();
        };

        const removeEntry = (card) => {
            card.remove();
            total = Math.max(0, total - 1);
            changed = true;
            setTitle();
            if (shown() === 0 && total > 0) loadMore();
            if (total === 0) {
                list.appendChild(paragraph(t('facerecognition', 'Nothing left here.'), 'fr-wl-empty'));
                bulk.textContent = '';
            }
        };

        const act = async (card, path, payload, buttons) => {
            buttons.forEach((b) => { b.disabled = true; });
            try {
                await call(path, 'POST', payload);
                removeEntry(card);
            } catch (e) {
                showError(t('facerecognition', 'That did not work: {error}', { error: e.message }));
                buttons.forEach((b) => { b.disabled = false; });
            }
        };

        const cardOf = (entry) => {
            const card = el('div', { class: 'fr-wl-entry' });
            card.appendChild(photoOf(entry));
            const info = el('div', { class: 'fr-wl-info' });
            info.appendChild(el('p', {}, [
                el('span', { class: 'fr-wl-label', text: t('facerecognition', 'Backup:') + ' ' }),
                el('strong', { text: describeDecision(entry.decision, entry.person, entry.hidden) }),
            ]));
            if (state === 'conflict') {
                entry.candidates.filter((c) => c.current).forEach((candidate) => {
                    info.appendChild(el('p', {}, [
                        el('span', { class: 'fr-wl-label', text: t('facerecognition', 'Now:') + ' ' }),
                        el('strong', { text: describeDecision(candidate.current.class, candidate.current.person, candidate.current.hidden) }),
                    ]));
                });
            }
            info.appendChild(el('p', { class: 'fr-wl-file' }, [
                entry.file
                    ? el('a', { href: entry.file, target: '_blank', rel: 'noopener', text: entry.path })
                    : el('span', { text: entry.path || t('facerecognition', 'unknown file') }),
            ]));
            (entry.reasons || []).forEach((reason) => {
                info.appendChild(paragraph(reasonText(reason), 'fr-dialog-note'));
            });

            const actions = el('div', { class: 'fr-wl-actions' });
            const buttons = [];
            const add = (label, kind, onClick) => {
                const node = button(label, kind, () => onClick());
                buttons.push(node);
                actions.appendChild(node);
            };
            const accept = (face) => act(card, '/waitlist/' + entry.id + '/accept', face === null ? {} : { face: face }, buttons);
            const discard = () => act(card, '/waitlist/discard', { ids: [entry.id] }, buttons);

            if (state === 'review' || state === 'conflict') {
                if (entry.candidates.length === 1) {
                    add(state === 'conflict' ? t('facerecognition', 'Take the backup') : t('facerecognition', 'Take it'),
                        'primary', () => accept(entry.candidates[0].id));
                } else if (entry.candidates.length > 1) {
                    entry.candidates.forEach((candidate, index) => {
                        add(t('facerecognition', 'Face {number}', { number: index + 1 }), '', () => accept(candidate.id));
                    });
                } else if (entry.canMark) {
                    add(t('facerecognition', 'Take the frame as a marking'), 'primary', () => accept(null));
                }
            }
            if (state === 'not_found' && entry.canMark) {
                add(t('facerecognition', 'Take the frame as a marking'), 'primary', () => accept(null));
            }
            add(state === 'conflict' ? t('facerecognition', 'Keep it as it is') : t('facerecognition', 'Discard'), '', discard);
            info.appendChild(actions);
            card.appendChild(info);
            return card;
        };

        const loadMore = async () => {
            more.disabled = true;
            let page;
            try {
                page = await call('/waitlist?state=' + encodeURIComponent(state) + '&offset=' + shown() + (old ? '&old=1' : ''));
            } catch (e) {
                showError(t('facerecognition', 'The list could not be loaded.'));
                more.disabled = false;
                return;
            }
            total = page.total;
            setTitle();
            page.entries.forEach((entry) => list.appendChild(cardOf(entry)));
            more.hidden = shown() >= total || page.entries.length === 0;
            more.disabled = false;
            if (total === 0 && !list.querySelector('.fr-wl-empty')) {
                list.appendChild(paragraph(t('facerecognition', 'Nothing left here.'), 'fr-wl-empty'));
            }
            renderBulk();
        };

        const renderBulk = () => {
            bulk.textContent = '';
            if (total === 0 || old) return;
            if (state === 'review') {
                bulk.appendChild(button(t('facerecognition', 'Take all with one face at the place'), '', () => acceptAll()));
            }
            if (state !== 'waiting') {
                bulk.appendChild(button(state === 'conflict'
                    ? t('facerecognition', 'Keep all as they are')
                    : t('facerecognition', 'Discard all'), '', () => discardAll()));
            }
        };

        const acceptAll = async () => {
            const sure = await ask(t('facerecognition', 'Take all with one face at the place?'), [
                paragraph(t('facerecognition', 'Every assignment to look at for which exactly one face is at the place is taken, as if you took each one. The others stay in the list.')),
            ], [
                { label: t('facerecognition', 'Cancel'), value: null },
                { label: t('facerecognition', 'Take them'), value: true, kind: 'primary' },
            ]);
            if (sure !== true) return;
            bulk.querySelectorAll('button').forEach((b) => { b.disabled = true; });
            let after = 0;
            let accepted = 0;
            try {
                for (;;) {
                    const result = await call('/waitlist/accept-all', 'POST', { state: state, after: after });
                    accepted += result.accepted;
                    after = result.last;
                    if (result.done) break;
                }
            } catch (e) {
                showError(t('facerecognition', 'That did not work: {error}', { error: e.message }));
            }
            if (accepted > 0) changed = true;
            showSuccess(n('facerecognition', '%n assignment taken.', '%n assignments taken.', accepted));
            list.textContent = '';
            await loadMore();
        };

        const discardAll = async () => {
            const sure = await ask(state === 'conflict'
                ? t('facerecognition', 'Keep all as they are?')
                : t('facerecognition', 'Discard all?'), [
                paragraph(state === 'conflict'
                    ? n('facerecognition', 'The %n conflict is discarded: the face keeps what it has now.', 'The %n conflicts are discarded: every face keeps what it has now.', total)
                    : n('facerecognition', 'The %n assignment of this list is discarded.', 'The %n assignments of this list are discarded.', total)),
                paragraph(t('facerecognition', 'A backup file still holds them.'), 'fr-dialog-note'),
            ], [
                { label: t('facerecognition', 'Cancel'), value: null, kind: 'primary' },
                { label: state === 'conflict' ? t('facerecognition', 'Keep all') : t('facerecognition', 'Discard all'), value: true },
            ]);
            if (sure !== true) return;
            try {
                await call('/waitlist/discard', 'POST', { state: state });
            } catch (e) {
                showError(t('facerecognition', 'That did not work: {error}', { error: e.message }));
                return;
            }
            list.textContent = '';
            await loadMore();
        };

        loadMore();
        dialogPromise.then(() => {
            if (changed) {
                document.dispatchEvent(new CustomEvent(NAMES_CHANGED));
            }
            this.load();
        });
    }

}

/**
 * Puts the section into the container and loads it.
 */
export function mountBackupSection(container) {
    const section = new BackupSection(container);
    section.load();
    return section;
}
