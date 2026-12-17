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
 * The questions asked before anything that deletes names: which faces to
 * group again, deleting every person, switching the analysis off, and
 * analyzing the photos again. Shared by the admin and the personal settings.
 *
 * Every dialog resolves with the answer, or null when it was cancelled, by a
 * button, by Escape or by a click next to it.
 */

import { showInfo, showSuccess } from '@nextcloud/dialogs';

export const KEEP_NAMED = 'named';
export const KEEP_MANUAL = 'manual';
export const KEEP_NONE = 'none';

export function el(tag, props, children) {
    const node = document.createElement(tag);
    for (const key in (props || {})) {
        if (key === 'class') {
            node.className = props[key];
        } else if (key === 'text') {
            node.textContent = props[key];
        } else {
            node.setAttribute(key, props[key]);
        }
    }
    for (const child of (children || [])) {
        if (child) node.appendChild(child);
    }
    return node;
}

/**
 * Shows a modal dialog and resolves with the value of the button pressed,
 * or null. A button can read the dialog when pressed, through its value
 * being a function; a value of undefined keeps the dialog open.
 *
 * @param {object} [options] { class: another class of the dialog }
 */
export function ask(title, body, buttons, options) {
    const dialog = el('dialog', { class: 'fr-dialog fr-settings-dialog' + (options && options.class ? ' ' + options.class : '') }, [
        el('h3', { class: 'fr-dialog-title', text: title }),
        el('div', { class: 'fr-dialog-content' }, body),
    ]);
    const actions = el('div', { class: 'fr-dialog-actions' });
    dialog.appendChild(actions);
    document.body.appendChild(dialog);

    return new Promise((resolve) => {
        let answered = false;
        const answer = (value) => {
            if (answered) return;
            answered = true;
            resolve(value);
            if (dialog.open) dialog.close();
            dialog.remove();
        };

        buttons.forEach((spec) => {
            const button = el('button', { type: 'button', class: spec.kind || 'secondary', text: spec.label });
            button.addEventListener('click', () => {
                const value = typeof spec.value === 'function' ? spec.value(dialog) : spec.value;
                if (value !== undefined) answer(value);
            });
            actions.appendChild(button);
        });

        dialog.addEventListener('close', () => answer(null));
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) answer(null);
        });

        dialog.showModal();
        // The safe answer has the focus, so that Enter never deletes anything.
        const safe = actions.querySelector('button.primary') || actions.querySelector('button');
        if (safe) safe.focus();
    });
}

/** Whether the names are written into the photos of the own account */
function xmpOn(cost) {
    return cost.xmp === 'sidecar' || cost.xmp === 'embedded';
}

export function paragraph(text, kind) {
    return el('p', { class: kind || '', text: text });
}

/**
 * The checkbox to write a backup before names are deleted.
 *
 * @param {boolean} checked Whether it is ticked at first: when the automatic
 *  backup is on
 */
function backupChoice(checked) {
    const input = el('input', { type: 'checkbox', class: 'checkbox', id: 'fr-backup-first' });
    input.checked = checked;
    return el('div', { class: 'fr-backup-choice' }, [
        input,
        el('label', { for: 'fr-backup-first', text: t('facerecognition', 'Write a backup into my files first') }),
    ]);
}

function backupChosen(dialog) {
    const input = dialog.querySelector('#fr-backup-first');
    return !!input && input.checked && !input.disabled;
}

export function option(name, value, label, description, checked, danger, idPrefix) {
    const id = (idPrefix || 'fr-option-') + value;
    const input = el('input', { type: 'radio', name: name, id: id, value: value });
    input.checked = checked;
    return el('div', { class: 'fr-option' + (danger ? ' fr-option-danger' : '') }, [
        input,
        el('label', { for: id }, [
            el('strong', { text: label }),
            el('span', { class: 'fr-option-description', text: description }),
        ]),
    ]);
}

/**
 * Which faces to group again, with what each option costs the own account.
 *
 * @param {object} cost What the server says each scope costs, from GET /regroup
 * @param {object} options { scopes: the scopes to offer, forAllAccounts: whether
 *  the setting is changed for every account (the admin settings), backup:
 *  whether the checkbox to write a backup first is ticked at first }
 * @return {Promise<object|null>} { scope, backup }: the scope chosen, and
 *  whether a backup is wanted first, which only an option that deletes names
 *  can want
 */
export function chooseRegroup(cost, options) {
    const scopes = options.scopes;
    const named = cost.scopes[KEEP_NAMED];
    const manual = cost.scopes[KEEP_MANUAL];
    const body = [];

    if (options.forAllAccounts) {
        body.push(paragraph(t('facerecognition', 'The new setting groups the faces of every account again. Choose what happens in your own account.')));
    } else {
        body.push(paragraph(t('facerecognition', 'Choose what stays when the faces are grouped again.')));
    }

    body.push(option('fr-regroup', KEEP_NAMED,
        t('facerecognition', 'Group only the unnamed faces again (recommended)'),
        n('facerecognition', 'Your person keeps its name, hidden ones included. Faces you assigned by hand stay where they are.',
            'All your %n persons keep their names, hidden ones included. Faces you assigned by hand stay where they are.', named.persons),
        true));

    if (scopes.indexOf(KEEP_MANUAL) !== -1) {
        body.push(option('fr-regroup', KEEP_MANUAL,
            t('facerecognition', 'Group everything again, keep what was set by hand'),
            n('facerecognition', '{lost} of %n person loses the name.', '{lost} of %n persons lose their names.',
                manual.persons, { lost: manual.personsLost })
            + ' '
            + n('facerecognition', '%n face you assigned by hand keeps its person.', '%n faces you assigned by hand keep their persons.',
                manual.manualFaces),
            false));
    }

    if (scopes.indexOf(KEEP_NONE) !== -1) {
        body.push(option('fr-regroup', KEEP_NONE,
            t('facerecognition', 'Group everything again, delete what was set by hand too'),
            n('facerecognition', 'Your person loses the name.', 'All %n persons lose their names.', named.persons)
            + ' '
            + n('facerecognition', 'The %n face set by hand is deleted too, with every marking.', 'The %n faces set by hand are deleted too, with every marking.',
                named.manualFaces),
            false, true));
    }

    const backup = backupChoice(!!options.backup);
    body.push(backup);

    if (xmpOn(cost)) {
        body.push(paragraph(t('facerecognition', 'Names that are deleted are also taken out of your photos, where this app wrote them.'), 'fr-dialog-note'));
    }

    if (options.forAllAccounts) {
        body.push(paragraph(t('facerecognition', 'The other options only change your own account. In every other account all the names stay.'), 'fr-dialog-note'));
    }
    body.push(paragraph(t('facerecognition', 'Before an option that deletes names, Nextcloud asks for your password.'), 'fr-dialog-note'));

    // Only an option that deletes names needs a backup.
    const backupInput = backup.querySelector('input');
    const followChoice = () => {
        const checked = body.map((node) => node.querySelector && node.querySelector('input[name="fr-regroup"]:checked')).find(Boolean);
        backupInput.disabled = !checked || checked.value === KEEP_NAMED;
        backup.classList.toggle('fr-disabled', backupInput.disabled);
    };
    body.forEach((node) => {
        if (node.querySelector) {
            node.querySelectorAll('input[name="fr-regroup"]').forEach((radio) => radio.addEventListener('change', followChoice));
        }
    });
    followChoice();

    return ask(
        options.forAllAccounts ? t('facerecognition', 'Group the faces again') : t('facerecognition', 'Group the persons again'),
        body,
        [
            { label: t('facerecognition', 'Cancel'), value: null },
            {
                label: options.forAllAccounts ? t('facerecognition', 'Apply') : t('facerecognition', 'Group again'),
                kind: 'primary',
                value: (dialog) => {
                    const checked = dialog.querySelector('input[name="fr-regroup"]:checked');
                    return checked ? { scope: checked.value, backup: backupChosen(dialog) } : null;
                },
            },
        ]);
}

/**
 * The last question before every person of the account is deleted.
 *
 * @param {object} options { backup: whether the checkbox to write a backup
 *  first is ticked at first; left out when it was asked before }
 * @return {Promise<object|null>} { backup }
 */
export function confirmDeleteAll(cost, options) {
    const none = cost.scopes[KEEP_NONE];
    const withBackup = options && options.backup !== undefined;
    return ask(t('facerecognition', 'Really delete all persons?'), [
        paragraph(n('facerecognition',
            'All the names and assignments of %n person are deleted, {manual} of them set by hand.',
            'All the names and assignments of %n persons are deleted, {manual} of them set by hand.',
            none.persons, { manual: none.manualFaces })),
        paragraph(t('facerecognition', 'Without a backup this cannot be undone. Afterwards all faces are grouped again, and you have to name every person again.')),
        xmpOn(cost) ? paragraph(t('facerecognition', 'The names are also taken out of your photos, where this app wrote them. What other programs wrote stays.')) : null,
        withBackup ? backupChoice(!!options.backup) : null,
    ], [
        { label: t('facerecognition', 'Cancel'), value: null, kind: 'primary' },
        { label: t('facerecognition', 'Delete for good'), value: (dialog) => ({ backup: backupChosen(dialog) }), kind: 'error' },
    ]);
}

/**
 * The question before the analysis of the own account is switched off.
 *
 * @param {object} options { backup: whether the checkbox to write a backup
 *  first is ticked at first, xmp: whether names this app wrote stay in the
 *  photos }
 * @return {Promise<object|null>} { backup }
 */
export function confirmDisable(options) {
    return ask(t('facerecognition', 'Switch the analysis off?'), [
        paragraph(t('facerecognition', 'All the analysis data is deleted, names and faces marked by hand included. When you switch it on again, all your photos are analyzed again.')),
        options && options.xmp ? paragraph(t('facerecognition', 'The names written into your photos stay there.')) : null,
        backupChoice(!!(options && options.backup)),
    ], [
        { label: t('facerecognition', 'Cancel'), value: null, kind: 'primary' },
        { label: t('facerecognition', 'Switch the analysis off'), value: (dialog) => ({ backup: backupChosen(dialog) }), kind: 'error' },
    ]);
}

/**
 * Writes the backup before names are deleted, if the last one does not hold
 * what there is now, and says which. Rejects when it could not be written:
 * then nothing may be deleted.
 *
 * @param {Function} post (url) => Promise of the answer
 * @return {Promise<object>} what the server says
 */
export async function writeSafetyBackup(post) {
    const result = await post(OC.generateUrl('apps/facerecognition/backup/safety'));
    const file = result.path.split('/').pop();
    if (result.written) {
        showSuccess(t('facerecognition', 'Backup written: {file}', { file: file }));
    } else {
        showInfo(t('facerecognition', 'The backup is up to date: {file}', { file: file }));
    }
    return result;
}

/**
 * Whether the automatic backup of the own account is on, which ticks the
 * checkbox to write a backup first. False when that cannot be said.
 *
 * @param {Function} get (url) => Promise of the answer
 * @return {Promise<boolean>}
 */
export async function autoBackupIsOn(get) {
    try {
        return (await get(OC.generateUrl('apps/facerecognition/backup'))).autoBackup === true;
    } catch (e) {
        return false;
    }
}

/**
 * Whether the photos that were already analyzed are analyzed again with the
 * new size of the images.
 *
 * @return {Promise<boolean|null>} true to analyze them again
 */
export function askReanalyze() {
    return ask(t('facerecognition', 'Analyze the photos again?'), [
        paragraph(t('facerecognition', 'The new size of the images is used for the photos analyzed from now on. The photos already analyzed, in every account, can be analyzed again with it. That can take a long time.')),
        paragraph(t('facerecognition', 'The names stay either way.'), 'fr-dialog-note'),
    ], [
        { label: t('facerecognition', 'Cancel'), value: null },
        { label: t('facerecognition', 'Analyze all again'), value: true },
        { label: t('facerecognition', 'Only new photos'), value: false, kind: 'primary' },
    ]);
}

/**
 * Asks for the password with the dialog of Nextcloud, if it was not given in
 * the last minutes. The server checks it again: this only spares the user a
 * refused request.
 *
 * @return {Promise<boolean>} Whether the password was confirmed
 */
export function confirmPassword() {
    return new Promise((resolve) => {
        const confirmation = window.OC && window.OC.PasswordConfirmation;
        if (!confirmation || typeof confirmation.requirePasswordConfirmation !== 'function') {
            resolve(true);
            return;
        }
        confirmation.requirePasswordConfirmation(() => resolve(true), {}, () => resolve(false));
    });
}
