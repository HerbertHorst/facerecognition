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
 * The photos other accounts share, in the personal settings: whether the own
 * account manages the faces on them itself, and whether the accounts it
 * shares photos with may correct the faces of the own account. Both are off
 * unless the user asks for them.
 */

import { showError, showSuccess } from '@nextcloud/dialogs';

import { ask, el, paragraph } from './settingsDialogs.js';
import { CHANGED } from './backupSection.js';

function url() {
    return OC.generateUrl('apps/facerecognition/shared');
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

function confirmStopHandling() {
    return ask(t('facerecognition', 'Stop managing the shared photos yourself?'), [
        paragraph(t('facerecognition', 'The faces of the photos shared with you are taken out of your persons on the next run of the background job. What you decided about them is remembered, and comes back if you switch this on again.')),
        paragraph(t('facerecognition', 'Your own photos, and the photos you share with others, stay as they are.')),
    ], [
        { label: t('facerecognition', 'Cancel'), value: null, kind: 'primary' },
        { label: t('facerecognition', 'Stop'), value: true },
    ]);
}

function confirmAllowEdit() {
    return ask(t('facerecognition', 'Let others correct your faces?'), [
        paragraph(t('facerecognition', 'Everybody who may change a photo you can both see can then say who a face of yours on that photo is, or that it is not who you said. That changes your persons: a name somebody else gives is a name in your account.')),
        paragraph(t('facerecognition', 'It is always a single face, never a whole person, and never a photo they cannot change themselves. You can switch it off at any time; what was corrected until then stays.')),
    ], [
        { label: t('facerecognition', 'Cancel'), value: null, kind: 'primary' },
        { label: t('facerecognition', 'Allow'), value: true },
    ]);
}

function toggle(id, label, description, checked, disabled) {
    const input = el('input', { type: 'checkbox', class: 'checkbox', id: id });
    input.checked = checked;
    input.disabled = !!disabled;
    return {
        input: input,
        node: el('div', { class: 'fr-shared-toggle' }, [
            input,
            el('label', { for: id, text: label }),
            paragraph(description, 'settings-hint'),
        ]),
    };
}

/**
 * The section.
 */
export class SharedSection {

    constructor(container) {
        this.container = container;
        this.status = null;
        document.addEventListener(CHANGED, () => this.load());
    }

    async load() {
        try {
            this.status = await call('GET');
        } catch (e) {
            this.status = null;
        }
        this.render();
    }

    render() {
        const root = this.container;
        root.textContent = '';
        root.appendChild(el('h2', { text: t('facerecognition', 'Shared photos') }));

        const status = this.status;
        if (status === null) {
            root.appendChild(paragraph(t('facerecognition', 'This setting cannot be shown right now.'), 'settings-hint'));
            return;
        }

        root.appendChild(paragraph(t('facerecognition', 'On a photo another account shares with you, you see the persons of that account, and cannot change them. Here you choose whether that stays so.'), 'settings-hint'));

        if (!status.analysis) {
            root.appendChild(paragraph(t('facerecognition', 'Switch the analysis on to use these settings.'), 'settings-hint'));
            return;
        }

        const handle = toggle('fr-shared-handle',
            t('facerecognition', 'Manage the faces on photos shared with me myself'),
            status.forced
                ? t('facerecognition', 'The administrator switched this on for every account: the photos shared with you are analyzed like your own.')
                : t('facerecognition', 'The photos shared with you are analyzed like your own: the faces on them are yours, to name, merge and correct, and they go to your own persons. Nothing changes for the account that shares them. The names it gave are shown to you as proposals.'),
            status.forced || status.handleShared, status.forced);
        handle.input.addEventListener('change', async () => {
            const wanted = handle.input.checked;
            if (!wanted && await confirmStopHandling() === null) {
                handle.input.checked = true;
                return;
            }
            this.save({ handleShared: wanted }, handle.input, wanted
                ? t('facerecognition', 'Saved. The background job looks for the photos shared with you on its next run.')
                : t('facerecognition', 'Saved. The background job takes the faces of the shared photos out on its next run.'));
        });
        root.appendChild(handle.node);

        const edit = toggle('fr-shared-edit',
            t('facerecognition', 'Let the accounts I share photos with correct my faces on them'),
            t('facerecognition', 'Who may change a photo you can both see can say who a face of yours on it is, or take a wrong name away. Always a single face, never a whole person.'),
            status.sharedEdit, false);
        edit.input.addEventListener('change', async () => {
            const wanted = edit.input.checked;
            if (wanted && await confirmAllowEdit() === null) {
                edit.input.checked = false;
                return;
            }
            this.save({ sharedEdit: wanted }, edit.input, t('facerecognition', 'Saved.'));
        });
        root.appendChild(edit.node);
    }

    async save(what, input, message) {
        input.disabled = true;
        try {
            this.status = await call('PUT', what);
        } catch (e) {
            showError(t('facerecognition', 'The setting could not be saved.'));
            this.render();
            return;
        }
        showSuccess(message);
        this.render();
    }
}

export function mountSharedSection(container) {
    const section = new SharedSection(container);
    section.load();
    return section;
}
