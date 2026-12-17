'use strict';

import { showError, showInfo, showSuccess } from '@nextcloud/dialogs';

import {
    KEEP_MANUAL,
    KEEP_NAMED,
    KEEP_NONE,
    askReanalyze,
    autoBackupIsOn,
    chooseRegroup,
    confirmDeleteAll,
    confirmPassword,
    ask,
    el,
    paragraph,
    writeSafetyBackup,
} from './settingsDialogs.js';

(function () {
    const state = {
        OK: 0,
        FALSE: 1,
        SUCCESS: 2,
        ERROR: 3,
    };

    /*
     * Helpers
     */
    function $(selector) {
        return document.querySelector(selector);
    }

    function show(el) {
        if (el) el.style.display = '';
    }

    function hide(el) {
        if (el) el.style.display = 'none';
    }

    function setText(el, text) {
        if (el) el.textContent = text;
    }

    function getJson(url, params) {
        let finalUrl = url;
        if (params) {
            const qs = new URLSearchParams();
            for (const key in params) {
                qs.append(key, params[key]);
            }
            finalUrl += (url.indexOf('?') === -1 ? '?' : '&') + qs.toString();
        }
        return fetch(finalUrl, {
            headers: { 'OCS-APIRequest': 'true', 'requesttoken': OC.requestToken },
            credentials: 'same-origin',
        }).then((response) => {
            if (!response.ok) {
                throw new Error('Request failed: ' + response.status);
            }
            return response.json();
        });
    }

    function postForm(url, data) {
        const body = new URLSearchParams();
        for (const key in data) {
            body.append(key, data[key]);
        }
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'OCS-APIRequest': 'true',
                'requesttoken': OC.requestToken,
            },
            credentials: 'same-origin',
            body: body.toString(),
        }).then((response) => {
            if (!response.ok) {
                throw new Error('Request failed: ' + response.status);
            }
            return response.json();
        });
    }

    /*
     * Progress
     */
    function checkProgress() {
        getJson(OC.generateUrl('/apps/facerecognition/process')).then((progress) => {
            const textEl = $('#progress-text');
            const barEl = $('#progress-bar');
            let desc = '';
            if (progress.status) {
                // The images pending for the fast pass are only meaningful when
                // the refinement is enabled: otherwise there is a single pass.
                const twoPasses = (progress.refinementEnabled !== false);
                const pendingImages = twoPasses ? (progress.pendingImages || 0) : 0;
                if (progress.processedImages == progress.totalImages) {
                    desc = t('facerecognition', 'The analysis is finished');
                    desc += ' - ';
                    desc += n('facerecognition', '%n image was analyzed', '%n images were analyzed', progress.totalImages);
                } else {
                    const remainingImages = (progress.totalImages - progress.processedImages);
                    const estimatedFinalizeDate = Date.now() + progress.estimatedFinalize * 1000;
                    desc = t('facerecognition', 'Analyzing images');
                    desc += ' - ';
                    desc += n('facerecognition', '%n image detected', '%n images detected', progress.totalImages);
                    if (pendingImages > 0) {
                        desc += ' - ';
                        desc += n('facerecognition', '%n image pending for the fast pass', '%n images pending for the fast pass', pendingImages);
                    }
                    desc += ' - ';
                    desc += n('facerecognition', '%n image in queue', '%n images in queue', remainingImages);
                    desc += ' - ';
                    desc += t('facerecognition', 'Ends approximately {estimatedFinalize}', { estimatedFinalize: OC.Util.relativeModifiedDate(estimatedFinalizeDate) });
                }
                setText(textEl, desc);
                if (barEl) {
                    if (twoPasses) {
                        // Every image is worked on twice, so the bar counts both
                        // passes. Otherwise it would not move at all while the
                        // fast pass goes over the whole library.
                        barEl.value = (progress.totalImages - pendingImages) + progress.processedImages;
                        barEl.max = progress.totalImages * 2;
                    } else {
                        barEl.value = progress.processedImages;
                        barEl.max = progress.totalImages;
                    }
                }
            } else {
                if (barEl) barEl.value = 0;
                desc = t('facerecognition', 'The analysis is not started yet');
                desc += ' - ';
                desc += n('facerecognition', '%n image in queue', '%n images in queue', progress.totalImages);
                setText(textEl, desc);
            }
        }).catch(() => {
            /* swallow polling errors */
        });
    }

    /*
     * Settings, applied together from the bar at the bottom.
     *
     * Each setting remembers the value it has on the server. A setting whose
     * value differs from it is a change waiting for "Apply": the bar counts
     * them, "Discard" and the undo icon of the row take them back.
     */
    const settings = [
        {
            key: 'analysis_image_area',
            range: '#image-area-range',
            value: '#image-area-value',
            restore: '#restore-image-area',
            parse: (value) => parseInt(value),
            format: (value) => getFourByThreeRelation(value),
        },
        {
            key: 'sensitivity',
            range: '#sensitivity-range',
            value: '#sensitivity-value',
            restore: '#restore-sensitivity',
            parse: (value) => parseFloat(value),
            format: (value) => value,
            regroups: true,
        },
        {
            key: 'min_confidence',
            range: '#min-confidence-range',
            value: '#min-confidence-value',
            restore: '#restore-min-confidence',
            parse: (value) => parseFloat(value),
            format: (value) => value,
            regroups: true,
        },
        {
            key: 'min_faces_in_cluster',
            range: '#min-no-faces-range',
            value: '#min-no-faces-value',
            restore: '#restore-min-no-faces',
            parse: (value) => parseInt(value),
            format: (value) => value,
        },
        {
            key: 'manual_search_enabled',
            checkbox: '#manual-search-checkbox',
            note: '#manual-search-note',
        },
    ];

    function current(setting) {
        if (setting.checkbox) {
            return $(setting.checkbox).checked ? 'true' : 'false';
        }
        return String(setting.parse($(setting.range).value));
    }

    function isChanged(setting) {
        return setting.saved !== undefined && current(setting) !== setting.saved;
    }

    function changedSettings() {
        return settings.filter(isChanged);
    }

    /** Shows the value of the setting as it is now in the form. */
    function render(setting) {
        if (setting.checkbox) {
            // The note comes with the option, before it is applied: it is
            // what the administrator has to read when switching it on.
            if ($(setting.checkbox).checked) {
                show($(setting.note));
            } else {
                hide($(setting.note));
            }
        } else {
            setText($(setting.value), setting.format($(setting.range).value));
            if (isChanged(setting)) {
                show($(setting.restore));
            } else {
                hide($(setting.restore));
            }
        }
        renderBar();
    }

    /** Puts the value the server has back in the form. */
    function restore(setting) {
        if (setting.saved === undefined) return;
        if (setting.checkbox) {
            $(setting.checkbox).checked = (setting.saved === 'true');
        } else {
            $(setting.range).value = setting.saved;
        }
        render(setting);
    }

    function renderBar() {
        const bar = $('#fr-apply-bar');
        if (!bar) return;
        const changes = changedSettings().length;
        if (changes > 0) {
            setText($('#fr-apply-count'), n('facerecognition', '%n unsaved change', '%n unsaved changes', changes));
            bar.hidden = false;
        } else {
            bar.hidden = true;
        }
    }

    function load(setting) {
        if (setting.checkbox) {
            setting.saved = $(setting.checkbox).checked ? 'true' : 'false';
            render(setting);
            return Promise.resolve();
        }
        return getJson(OC.generateUrl('apps/facerecognition/getappvalue'), {
            type: setting.key,
        }).then((data) => {
            if (data.status === state.OK) {
                const range = $(setting.range);
                range.value = setting.parse(data.value);
                // What the range made of it, since it rounds to its step.
                setting.saved = String(setting.parse(range.value));
                render(setting);
            }
        }).catch(() => { /* ignore */ });
    }

    function bindSettings() {
        settings.forEach((setting) => {
            const input = $(setting.checkbox || setting.range);
            if (!input) return;
            input.addEventListener(setting.checkbox ? 'change' : 'input', () => render(setting));
            const undo = setting.restore ? $(setting.restore) : null;
            if (undo) {
                undo.addEventListener('click', (event) => {
                    event.preventDefault();
                    restore(setting);
                });
            }
        });

        const discard = $('#fr-apply-discard');
        if (discard) {
            discard.addEventListener('click', () => settings.forEach(restore));
        }
        const apply = $('#fr-apply-save');
        if (apply) {
            apply.addEventListener('click', () => {
                apply.disabled = true;
                applyChanges().finally(() => {
                    apply.disabled = false;
                    renderBar();
                });
            });
        }

        // Leaving the page with changes that were not applied loses them.
        window.addEventListener('beforeunload', (event) => {
            if (changedSettings().length > 0) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
    }

    function postJson(url) {
        return fetch(url, {
            method: 'POST',
            headers: { 'OCS-APIRequest': 'true', 'requesttoken': OC.requestToken },
            credentials: 'same-origin',
        }).then((response) => {
            if (!response.ok) {
                throw new Error('Request failed: ' + response.status);
            }
            return response.json();
        });
    }

    /**
     * Asks what has to be asked, then saves the changes. Nothing is saved when
     * a question is cancelled.
     */
    async function applyChanges() {
        const changes = changedSettings();
        if (changes.length === 0) return;

        // A change of the clustering asks what happens to the names of the
        // own account, if it has any. Every other account keeps them.
        let scope = KEEP_NAMED;
        let backup = false;
        if (changes.some((setting) => setting.regroups)) {
            let cost;
            try {
                cost = await getJson(OC.generateUrl('apps/facerecognition/regroup'));
            } catch (e) {
                showError(t('facerecognition', 'The change could not be applied.'));
                return;
            }
            if (cost.hasPersons) {
                const answer = await chooseRegroup(cost, {
                    scopes: [KEEP_NAMED, KEEP_MANUAL, KEEP_NONE],
                    forAllAccounts: true,
                    backup: await autoBackupIsOn(getJson),
                });
                if (answer === null) return;
                scope = answer.scope;
                backup = answer.backup;
                if (scope === KEEP_NONE && await confirmDeleteAll(cost) === null) return;
            }
        }

        let reanalyze = false;
        if (changes.some((setting) => setting.key === 'analysis_image_area')) {
            reanalyze = await askReanalyze();
            if (reanalyze === null) return;
        }

        if (scope !== KEEP_NAMED && !(await confirmPassword())) {
            showInfo(t('facerecognition', 'Nothing was changed.'));
            return;
        }

        if (backup) {
            try {
                await writeSafetyBackup(postJson);
            } catch (e) {
                showError(t('facerecognition', 'The backup could not be written. Nothing was changed.'));
                return;
            }
        }

        for (const setting of changes) {
            let data;
            try {
                data = await postForm(OC.generateUrl('apps/facerecognition/setappvalue'), {
                    type: setting.key,
                    value: current(setting),
                });
            } catch (e) {
                data = { status: state.ERROR };
            }
            if (data.status !== state.SUCCESS) {
                // The server can propose another value, for the image area.
                if (setting.range && data.value !== undefined) {
                    $(setting.range).value = setting.parse(data.value);
                    render(setting);
                }
                let message = t('facerecognition', 'The change could not be applied.');
                if (data.message) message += ' - ' + data.message;
                showError(message);
                return;
            }
            setting.saved = current(setting);
            render(setting);
        }

        if (scope !== KEEP_NAMED) {
            try {
                await postJson(OC.generateUrl('apps/facerecognition/regroup/' + scope));
            } catch (e) {
                showError(t('facerecognition', 'The settings were saved, but your account could not be grouped again. Nothing was deleted.'));
                return;
            }
        }
        if (reanalyze) {
            try {
                await postJson(OC.generateUrl('apps/facerecognition/reanalyze'));
            } catch (e) {
                showError(t('facerecognition', 'The settings were saved, but the photos could not be marked to be analyzed again.'));
                return;
            }
        }

        if (scope === KEEP_NAMED) {
            showSuccess(t('facerecognition', 'The changes were saved. They are used from the next run of the background job on, and all the names stay.'));
        } else {
            showSuccess(t('facerecognition', 'The changes were saved. The faces of your account are grouped again on the next run of the background job.'));
        }
    }

    /*
     * Utils
     */
    function getFourByThreeRelation(area) {
        const width = Math.sqrt(area * 4 / 3);
        const height = (width * 3 / 4);
        return Math.floor(width) + 'x' + Math.floor(height) + ' (4x3)';
    }

    /*
     * The previous model: how far its names came along, and deleting its
     * data once they did.
     */
    function loadPreviousModel() {
        const box = $('#fr-previous-model');
        if (!box) return;
        getJson(OC.generateUrl('/apps/facerecognition/model-transfer')).then((data) => {
            renderPreviousModel(box, data.previous);
        }).catch(() => {
            box.replaceChildren();
        });
    }

    function renderPreviousModel(box, previous) {
        box.replaceChildren();
        if (!previous) return;
        const name = previous.name ? previous.name + ' (' + previous.model + ')' : String(previous.model);
        box.appendChild(paragraph(t('facerecognition', 'Previous model: {model}. Its data stays until you delete it, so that switching back finds everything: {images} photos.', {
            model: name,
            images: previous.images,
        })));
        if (!previous.done) {
            box.appendChild(paragraph(t('facerecognition', 'The names come along into the current model photo by photo, as it analyzes them: {analyzed} of {total} photos. Once it is through, you can delete the data of the previous model here.', {
                analyzed: previous.analyzed,
                total: previous.total,
            }), 'settings-hint'));
            return;
        }
        box.appendChild(paragraph(t('facerecognition', 'The current model analyzed all photos, and the names came along. Whatever still waits for the user is in the personal settings of each account.'), 'settings-hint'));
        const button = el('button', { type: 'button', text: t('facerecognition', 'Delete the data of the previous model …') });
        button.addEventListener('click', () => deletePreviousModel(box, previous, name));
        box.appendChild(button);
    }

    async function deletePreviousModel(box, previous, name) {
        const sure = await ask(t('facerecognition', 'Delete the data of the previous model?'), [
            paragraph(t('facerecognition', 'The faces and groups of model {model} are deleted in every account, with the names given there. The current model keeps its own, names included.', { model: name })),
            paragraph(t('facerecognition', 'Switching back to it afterwards means analyzing all photos again.'), 'fr-dialog-note'),
        ], [
            { label: t('facerecognition', 'Cancel'), value: null, kind: 'primary' },
            { label: t('facerecognition', 'Delete for good'), value: true, kind: 'error' },
        ]);
        if (!sure) return;
        if (!(await confirmPassword())) {
            showInfo(t('facerecognition', 'Nothing was changed.'));
            return;
        }
        try {
            await postForm(OC.generateUrl('/apps/facerecognition/model-transfer/delete-previous'), {});
        } catch (e) {
            showError(t('facerecognition', 'The data of the previous model could not be deleted.'));
            return;
        }
        showSuccess(t('facerecognition', 'The data of the previous model is deleted.'));
        loadPreviousModel();
    }

    /*
     * Bootstrap
     */
    function init() {
        bindSettings();
        settings.forEach(load);
        loadPreviousModel();

        checkProgress();
        window.setInterval(checkProgress, 5000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
