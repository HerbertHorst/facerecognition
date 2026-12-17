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
 * Whether the names are written into the photos of the own account, in the
 * personal settings: off, into a sidecar file, or into the photo file, with
 * what the photos hold now.
 */

import { showError, showSuccess } from '@nextcloud/dialogs';

import { ask, el, option, paragraph } from './settingsDialogs.js';
import { CHANGED } from './backupSection.js';

export const XMP_OFF = 'off';
export const XMP_SIDECAR = 'sidecar';
export const XMP_EMBEDDED = 'embedded';
export const XMP_REMOVE = 'remove';

/** How often the page looks again while the background job has work */
const POLL_EVERY = 30 * 1000;

function url() {
    return OC.generateUrl('apps/facerecognition/xmp');
}

async function call(method, body) {
    const response = await fetch(url(), {
        method: method || 'GET',
        headers: {
            'Content-Type': 'application/json',
            'OCS-APIRequest': 'true',
            'requesttoken': OC.requestToken,
        },
        credentials: 'same-origin',
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });
    if (!response.ok) {
        throw new Error('Request failed: ' + response.status);
    }
    return response.json();
}

/**
 * Whether names this app wrote are in the photos and stay there when the
 * analysis is switched off, for its dialog. Not when they are being taken
 * out: that goes on without the analysis. False when that cannot be said.
 *
 * @return {Promise<boolean>}
 */
export async function xmpNamesStay() {
    try {
        const status = await call('GET');
        if (isOn(status.mode)) {
            return true;
        }
        // Left in the photos after "Off": switching the analysis off makes
        // the app forget them, so they cannot be taken out any more.
        return status.mode === XMP_OFF && status.written + countOf(status.stuck || {}) > 0;
    } catch (e) {
        return false;
    }
}

function isOn(mode) {
    return mode === XMP_SIDECAR || mode === XMP_EMBEDDED;
}

/** Why photos were not written, for the user */
function failedText(reason, count) {
    switch (reason) {
    case 'not_own':
        return n('facerecognition', '%n photo is not in your own files: shared with you, or on an external storage.',
            '%n photos are not in your own files: shared with you, or on an external storage.', count);
    case 'size':
        return n('facerecognition', '%n photo has other dimensions than when it was analyzed.',
            '%n photos have other dimensions than when they were analyzed.', count);
    case 'unreadable':
        return n('facerecognition', '%n photo or its sidecar file holds XMP that cannot be read.',
            '%n photos or their sidecar files hold XMP that cannot be read.', count);
    case 'other_regions':
        return n('facerecognition', '%n photo has face regions of another program, measured on another size of the picture.',
            '%n photos have face regions of another program, measured on another size of the picture.', count);
    case 'too_big':
        return n('facerecognition', '%n photo would hold more XMP than a JPEG file can.',
            '%n photos would hold more XMP than a JPEG file can.', count);
    case 'missing':
        return n('facerecognition', '%n photo is gone.', '%n photos are gone.', count);
    default:
        return n('facerecognition', '%n photo could not be written right now and is tried again.',
            '%n photos could not be written right now and are tried again.', count);
    }
}

function countOf(counts) {
    return Object.keys(counts).reduce((sum, key) => sum + counts[key], 0);
}

/** Why the names could not be taken out of photos, for the user */
function stuckText(reason, count) {
    switch (reason) {
    case 'unreadable':
        return n('facerecognition', 'The names could not be taken out of %n photo: its XMP or its sidecar file cannot be read any more.',
            'The names could not be taken out of %n photos: their XMP or their sidecar files cannot be read any more.', count);
    default:
        return n('facerecognition', 'The names could not be taken out of %n photo.',
            'The names could not be taken out of %n photos.', count);
    }
}

/**
 * The question before the names go into the photo files, or out of them
 * into sidecar files.
 */
function confirmEmbedded() {
    return ask(t('facerecognition', 'Write the names into the photo files?'), [
        paragraph(t('facerecognition', 'Your JPEG photos are saved again with the names in them. The picture stays the same, byte for byte: only the XMP in the file changes. Other formats get a sidecar file.')),
        el('ul', { class: 'fr-xmp-list' }, [
            el('li', { text: t('facerecognition', 'The sync clients on your computers and phones download every changed photo again.') }),
            el('li', { text: t('facerecognition', 'Nextcloud keeps the previous version of every changed photo, until old versions are cleaned up. That takes space.') }),
            el('li', { text: t('facerecognition', 'Whenever a name changes, the photo is saved again.') }),
        ]),
    ], [
        { label: t('facerecognition', 'Cancel'), value: null, kind: 'primary' },
        { label: t('facerecognition', 'Write into the photos'), value: true },
    ]);
}

function confirmSidecarFromEmbedded() {
    return ask(t('facerecognition', 'Move the names into sidecar files?'), [
        paragraph(t('facerecognition', 'The names are taken out of the photo files and written into a sidecar file next to each photo. Every photo is saved once more, with what other programs wrote in it kept.')),
    ], [
        { label: t('facerecognition', 'Cancel'), value: null, kind: 'primary' },
        { label: t('facerecognition', 'Move into sidecar files'), value: true },
    ]);
}

/**
 * What happens to what was written, when writing stops.
 *
 * @return {Promise<string|null>} XMP_OFF to leave it, XMP_REMOVE to take it
 *  out, or null
 */
function chooseStop(status) {
    const embedded = status.mode === XMP_EMBEDDED;
    return ask(t('facerecognition', 'Stop writing the names?'), [
        paragraph(n('facerecognition', 'The names are in %n photo now.', 'The names are in %n photos now.', status.written)),
        option('fr-xmp-stop', XMP_OFF,
            t('facerecognition', 'Leave the names in the photos'),
            t('facerecognition', 'Nothing is changed in your photos. Names you change from now on are not written any more.'),
            true, false, 'fr-xmp-stop-'),
        option('fr-xmp-stop', XMP_REMOVE,
            t('facerecognition', 'Take the names out of the photos'),
            embedded
                ? t('facerecognition', 'Only what this app wrote is taken out, what other programs wrote stays. Every photo is saved again.')
                : t('facerecognition', 'Only what this app wrote is taken out, what other programs wrote stays. Sidecar files this app made are deleted.'),
            false, false, 'fr-xmp-stop-'),
    ], [
        { label: t('facerecognition', 'Cancel'), value: null },
        {
            label: t('facerecognition', 'Apply'),
            kind: 'primary',
            value: (dialog) => {
                const checked = dialog.querySelector('input[name="fr-xmp-stop"]:checked');
                return checked ? checked.value : null;
            },
        },
    ]);
}

function confirmTakeOut(count) {
    return ask(t('facerecognition', 'Take the names out of the photos?'), [
        paragraph(n('facerecognition', 'The names this app wrote are taken out of %n photo. What other programs wrote stays.',
            'The names this app wrote are taken out of %n photos. What other programs wrote stays.', count)),
    ], [
        { label: t('facerecognition', 'Cancel'), value: null, kind: 'primary' },
        { label: t('facerecognition', 'Take them out'), value: true },
    ]);
}

/**
 * The section.
 */
export class XmpSection {

    constructor(container) {
        this.container = container;
        this.status = null;
        this.timer = null;
        document.addEventListener(CHANGED, () => this.load());
    }

    async load() {
        try {
            this.status = await call('GET');
        } catch (e) {
            this.status = null;
        }
        this.render();
        this.poll();
    }

    poll() {
        clearTimeout(this.timer);
        const status = this.status;
        const busy = status && (status.waiting > 0 || status.removing > 0);
        if (busy) {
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
        root.appendChild(el('h2', { text: t('facerecognition', 'Names in the photos') }));

        const status = this.status;
        if (status === null) {
            root.appendChild(paragraph(t('facerecognition', 'This setting cannot be shown right now.'), 'settings-hint'));
            return;
        }

        root.appendChild(paragraph(t('facerecognition', 'Writes the names of your persons into your photos as XMP, the standard that photo programs such as digiKam, Lightroom, darktable or Immich read. So the names stay with the photos, also without this app. Only named persons that are not hidden are written, and only into the photos in your own files.'), 'settings-hint'));

        if (status.mode === XMP_REMOVE) {
            root.appendChild(el('p', { class: 'fr-xmp-state' }, [
                el('span', { class: 'icon-loading-small' }),
                document.createTextNode(' ' + n('facerecognition',
                    'The names are taken out of %n photo on the next runs of the background job.',
                    'The names are taken out of %n photos on the next runs of the background job.', status.removing)),
            ]));
            this.renderState(root);
            return;
        }
        if (!status.analysis) {
            root.appendChild(paragraph(t('facerecognition', 'Switch the analysis on to write the names into your photos.'), 'settings-hint'));
            return;
        }

        const choices = el('div', { class: 'fr-xmp-choices' }, [
            option('fr-xmp', XMP_OFF, t('facerecognition', 'Off'),
                t('facerecognition', 'Nothing is written into your photos.'),
                status.mode === XMP_OFF, false, 'fr-xmp-'),
            option('fr-xmp', XMP_SIDECAR, t('facerecognition', 'Into a sidecar file'),
                t('facerecognition', 'Next to every photo a small file with the same name and .xmp at the end, for example photo.jpg.xmp. The photos stay as they are.'),
                status.mode === XMP_SIDECAR, false, 'fr-xmp-'),
            option('fr-xmp', XMP_EMBEDDED, t('facerecognition', 'Into the photo file'),
                t('facerecognition', 'Into the JPEG files themselves, so that the names go wherever the photo goes. Other formats get a sidecar file. The photos are saved again.'),
                status.mode === XMP_EMBEDDED, false, 'fr-xmp-'),
        ]);
        root.appendChild(choices);

        const apply = el('button', { type: 'button', class: 'primary', text: t('facerecognition', 'Apply') });
        const chosen = () => {
            const checked = choices.querySelector('input[name="fr-xmp"]:checked');
            return checked ? checked.value : status.mode;
        };
        const follow = () => {
            apply.disabled = chosen() === status.mode;
        };
        choices.querySelectorAll('input[name="fr-xmp"]').forEach((radio) => radio.addEventListener('change', follow));
        apply.addEventListener('click', () => this.apply(chosen(), apply));
        follow();
        root.appendChild(el('div', { class: 'fr-xmp-actions' }, [apply]));

        this.renderState(root);
    }

    renderState(root) {
        const status = this.status;
        const lines = [];
        if (isOn(status.mode)) {
            lines.push(n('facerecognition', 'The names are in %n photo.', 'The names are in %n photos.', status.written));
            if (status.waiting > 0) {
                lines.push(n('facerecognition', '%n photo is written on the next runs of the background job.',
                    '%n photos are written on the next runs of the background job.', status.waiting));
            }
            if (status.later > 0) {
                lines.push(n('facerecognition', '%n photo waits for its analysis, or for you to look at it under the backup.',
                    '%n photos wait for their analysis, or for you to look at them under the backup.', status.later));
            }
            if (status.unknown > 0) {
                lines.push(n('facerecognition', '%n photo is left out: it is not known how it is turned (HEIC photos, for example).',
                    '%n photos are left out: it is not known how they are turned (HEIC photos, for example).', status.unknown));
            }
        } else if (status.mode === XMP_OFF && status.written > 0) {
            lines.push(n('facerecognition', 'The names are still in %n photo, from before.',
                'The names are still in %n photos, from before.', status.written));
        }
        // What could not be written, while it is written; what could not be
        // taken out, also when off.
        const failed = isOn(status.mode) ? (status.failed || {}) : {};
        const stuck = status.stuck || {};
        Object.keys(failed).sort().forEach((reason) => {
            lines.push(failedText(reason, failed[reason]));
        });
        Object.keys(stuck).sort().forEach((reason) => {
            lines.push(stuckText(reason, stuck[reason]));
        });
        const state = el('div', { class: 'fr-xmp-state' }, lines.map((line) => paragraph(line)));
        const holding = status.written + countOf(stuck);
        if (status.mode === XMP_OFF && holding > 0) {
            const takeOut = el('button', { type: 'button', text: t('facerecognition', 'Take the names out of the photos') });
            takeOut.addEventListener('click', async () => {
                if (await confirmTakeOut(holding) === null) return;
                this.save(XMP_REMOVE, takeOut);
            });
            state.appendChild(takeOut);
        }
        if (state.childNodes.length > 0) root.appendChild(state);
    }

    async apply(mode, button) {
        const status = this.status;
        if (mode === status.mode) return;
        let target = mode;
        if (mode === XMP_EMBEDDED) {
            if (await confirmEmbedded() === null) return;
        } else if (mode === XMP_SIDECAR && status.mode === XMP_EMBEDDED && status.written > 0) {
            if (await confirmSidecarFromEmbedded() === null) return;
        } else if (mode === XMP_OFF && isOn(status.mode) && status.written > 0) {
            target = await chooseStop(status);
            if (target === null) return;
        }
        await this.save(target, button);
    }

    async save(mode, button) {
        button.disabled = true;
        try {
            this.status = await call('PUT', { mode: mode });
        } catch (e) {
            button.disabled = false;
            showError(t('facerecognition', 'The setting could not be saved.'));
            return;
        }
        if (isOn(this.status.mode)) {
            showSuccess(t('facerecognition', 'Saved. The background job writes the names on its next runs.'));
        } else if (this.status.mode === XMP_REMOVE) {
            showSuccess(t('facerecognition', 'Saved. The background job takes the names out on its next runs.'));
        } else {
            showSuccess(t('facerecognition', 'Saved.'));
        }
        this.render();
        this.poll();
    }
}

export function mountXmpSection(container) {
    const section = new XmpSection(container);
    section.load();
    return section;
}
