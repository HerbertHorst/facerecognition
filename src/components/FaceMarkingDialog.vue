<!--
  - @copyright Copyright (c) 2026 Matias De lellis <mati86dl@gmail.com>
  -
  - @license AGPL-3.0-or-later
  -->
<template>
	<Teleport to="body">
		<div class="facerecognition-marking" @keydown.stop="onKeyDown">
			<div class="facerecognition-marking__backdrop" @click="close" />
			<div ref="dialog"
				class="facerecognition-marking__dialog"
				role="dialog"
				aria-modal="true"
				aria-labelledby="facerecognition-marking-title"
				tabindex="-1">
				<header class="facerecognition-marking__header">
					<h2 id="facerecognition-marking-title">
						{{ t('facerecognition', 'Mark faces') }}
						<!-- Whose the photo and the faces shown are, said once, for all of them -->
						<span v-if="othersShown" class="facerecognition-marking__from">{{ fromAccount }}</span>
					</h2>
					<button type="button"
						class="facerecognition-marking__close icon-close"
						:aria-label="t('facerecognition', 'Close')"
						:title="t('facerecognition', 'Close')"
						@click="close" />
				</header>

				<div class="facerecognition-marking__content" :class="{ 'icon-loading': loading }">
					<div class="facerecognition-marking__stage">
						<FaceMarkingStage :src="previewUrl"
							:faces="stageFaces"
							:regions="stageRegions"
							:rect="rect"
							:drawing-enabled="canDraw"
							@update:rect="onRect"
							@select="selectFace"
							@image-error="loadError = t('facerecognition', 'The photo could not be loaded.')" />
						<Transition name="facerecognition-marking__notice-">
							<div v-if="notice" class="facerecognition-marking__notice" role="status">
								{{ notice }}
							</div>
						</Transition>
					</div>

					<div class="facerecognition-marking__side">
						<p v-if="loadError" class="facerecognition-marking-note error" role="alert">
							{{ loadError }}
							<button type="button" @click="load">
								{{ t('facerecognition', 'Try again') }}
							</button>
						</p>
						<p v-else-if="loaded && !image" class="facerecognition-marking-note warning">
							{{ t('facerecognition', 'The size of this photo could not be read, so nothing can be marked on it.') }}
						</p>

						<p v-if="loaded && image && !analyzed" class="facerecognition-marking-note">
							{{ t('facerecognition', 'This photo is shared with you, and its faces are managed by the account that shares it. To name and correct them yourself, switch on "Manage the faces on photos shared with me myself" in your personal settings.') }}
						</p>

						<p v-if="hint" class="facerecognition-marking__hint">
							{{ hint }}
						</p>
						<p v-if="image && analyzed && !othersShown && !manualSearch" class="facerecognition-marking-note">
							{{ t('facerecognition', 'A face you mark is saved with its name on this photo. It is not searched for in other photos, since the administrator has not enabled the search of marked areas.') }}
						</p>

						<!-- A new marking -->
						<div v-if="rect && !selectedFaces.length && !selectedOther" class="facerecognition-marking__fields">
							<AutocompleteInput ref="name"
								:value="name"
								:placeholder="t('facerecognition', 'Name')"
								:title="t('facerecognition', 'Name')"
								@update:value="name = $event"
								@submit="saveMarking(true)"
								@cancel="rect = null" />
							<p v-if="saveError" class="facerecognition-marking-note error" role="alert">
								{{ saveError }}
							</p>
							<div class="facerecognition-marking-actions">
								<button type="button" @click="rect = null">
									{{ t('facerecognition', 'Cancel') }}
								</button>
								<button v-if="manualSearch"
									type="button"
									:title="t('facerecognition', 'For an area with several faces the analysis missed: it is searched again on the next run of the analysis.')"
									:disabled="saving"
									@click="saveRegion">
									{{ t('facerecognition', 'Search area for faces') }}
								</button>
								<button type="button" :disabled="saving" @click="saveMarking(false)">
									{{ t('facerecognition', 'Save without name') }}
								</button>
								<button type="button"
									class="primary"
									:disabled="saving || !name.trim()"
									@click="saveMarking(true)">
									{{ t('facerecognition', 'Save') }}
								</button>
							</div>
						</div>

						<!-- Faces that are there, one or several -->
						<FaceSelectionPanel v-if="selectedFaces.length"
							ref="panel"
							:faces="selectedFaces"
							:limits="limits"
							:manual-search="manualSearch"
							@done="onChanged"
							@cancel="selectedFaceIds = []" />

						<!-- A face of another account -->
						<OtherFacePanel v-if="selectedOther"
							ref="otherPanel"
							:face="selectedOther.face"
							:other="selectedOther.other"
							@done="onChanged"
							@cancel="selectedOtherId = null" />

						<p v-if="analyzed && others.length" class="facerecognition-marking__others">
							<input id="facerecognition-show-others"
								v-model="showOthers"
								class="checkbox"
								type="checkbox">
							<label for="facerecognition-show-others">{{ t('facerecognition', 'Show the faces of other accounts') }}</label>
						</p>

						<FaceRegionList v-if="regions.length"
							:regions="regions"
							:manual-search="manualSearch"
							@highlight="highlightedRegionId = $event"
							@done="onRegionRemoved" />

						<ul class="facerecognition-marking__legend">
							<li><i class="facerecognition-marking-swatch origin-auto" />{{ t('facerecognition', 'Found by the analysis') }}</li>
							<li><i class="facerecognition-marking-swatch origin-manual" />✎ {{ t('facerecognition', 'Marked by hand') }}</li>
							<li><i class="facerecognition-marking-swatch" />{{ t('facerecognition', 'Used for the recognition') }}</li>
							<li><i class="facerecognition-marking-swatch clustering-pending" />{{ t('facerecognition', 'Waiting') }}</li>
							<li><i class="facerecognition-marking-swatch clustering-excluded" />{{ t('facerecognition', 'Not used') }}</li>
							<li><i class="facerecognition-marking-swatch ignored" />{{ t('facerecognition', 'Ignored') }}</li>
							<li v-if="othersShown"><i class="facerecognition-marking-swatch origin-other" />{{ t('facerecognition', 'Of another account') }}</li>
						</ul>
					</div>
				</div>
			</div>
		</div>
	</Teleport>
</template>

<script>
import { translate as t, translatePlural as n } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

import AutocompleteInput from './AutocompleteInput.vue'
import FaceMarkingStage from './FaceMarkingStage.vue'
import FaceRegionList from './FaceRegionList.vue'
import FaceSelectionPanel from './FaceSelectionPanel.vue'
import OtherFacePanel from './OtherFacePanel.vue'
import { addManualFace, addManualRegion, getFacesOfFile } from '../services/FacesService.js'
import { errorText, isOtherKey, otherKey, stageFaceOf, stageOtherFaceOf, stageRegionOf } from '../services/faceMarking.js'

/** How long what was just saved is told over the photo */
const NOTICE_MS = 4000

const FOCUSABLE = 'a[href], button:not(:disabled), input:not(:disabled), [tabindex]:not([tabindex="-1"])'

/**
 * The faces of one photo, on the photo: what the analysis found and what the
 * user marked, with the state of each. The user draws a rectangle to mark a
 * face the analysis missed, or a region to be searched again, and clicks a
 * face to name, ignore or delete it.
 */
export default {
	name: 'FaceMarkingDialog',

	components: {
		AutocompleteInput,
		FaceMarkingStage,
		FaceRegionList,
		FaceSelectionPanel,
		OtherFacePanel,
	},

	props: {
		fileId: {
			type: Number,
			required: true,
		},
		/** Changes with the file, so that an old preview of it is not shown */
		etag: {
			type: String,
			default: '',
		},
	},

	emits: [
		/** The dialog was closed; with true if anything was changed in it */
		'close',
	],

	setup() {
		return { t }
	},

	data() {
		return {
			loading: true,
			loaded: false,
			loadError: '',
			faces: [],
			regions: [],
			limits: { minFaceSize: 0, minConfidence: 0 },
			manualSearch: false,
			/** The size of the photo, in the pixels the faces are in; null if it could not be read */
			image: null,
			/** The rectangle drawn, in fractions of the photo */
			rect: null,
			name: '',
			saving: false,
			saveError: '',
			/** The faces selected, in the order they were picked; several with Ctrl+click */
			selectedFaceIds: [],
			/** Whether the photo is one the user has faces of their own on: not one shared with them, unless they asked for that */
			analyzed: true,
			/** The faces the other accounts have on the photo, account by account */
			others: [],
			/** Whether they are drawn on a photo the user has faces of their own on */
			showOthers: false,
			/** The face of another account that is selected, as the photo knows it */
			selectedOtherId: null,
			/** The region the pointer is on in the list, shown on the photo */
			highlightedRegionId: null,
			/** What was just saved, told over the photo for a moment */
			notice: '',
			/** Whether anything was saved, for whoever opened the dialog */
			changed: false,
		}
	},

	computed: {
		previewUrl() {
			const params = new URLSearchParams({ fileId: this.fileId, x: 2048, y: 2048, a: 1, v: this.etag })
			return generateUrl('/core/preview') + '?' + params
		},

		/** Marking is for the photos the user has faces of their own on. */
		canDraw() {
			return !!this.image && !this.saving && this.analyzed
		},

		/** On a photo that is only shared, the faces of the others are all there is. */
		othersShown() {
			return this.others.length > 0 && (!this.analyzed || this.showOthers)
		},

		/** Whose the faces shown are, in a sentence. */
		fromAccount() {
			const users = this.others.map((other) => other.userName).join(', ')
			return this.analyzed
				? n('facerecognition',
					'Shown are the faces of the account of {users}, not your own.',
					'Shown are the faces of the accounts of {users}, not your own.',
					this.others.length, { users })
				: n('facerecognition',
					'This photo and its faces come from the account of {users}.',
					'This photo and its faces come from the accounts of {users}.',
					this.others.length, { users })
		},

		/** The face of another account that is selected, with its account. */
		selectedOther() {
			if (this.selectedOtherId === null || !this.othersShown) {
				return null
			}
			for (const other of this.others) {
				const face = other.faces.find((candidate) => otherKey(candidate.id) === this.selectedOtherId)
				if (face) {
					return { face, other }
				}
			}
			return null
		},

		/** The faces selected that are on the photo, in the order they were picked. */
		selectedFaces() {
			return this.selectedFaceIds
				.map((id) => this.faces.find((face) => face.id === id))
				.filter((face) => face !== undefined)
		},

		stageFaces() {
			if (!this.image) {
				return []
			}
			// The smaller ones last, and so on top: a face inside the box of
			// another one can still be clicked.
			const own = [...this.faces]
				.sort((a, b) => b.width * b.height - a.width * a.height)
				.map((face) => stageFaceOf(face, this.image, this.limits, this.manualSearch, this.selectedFaceIds.includes(face.id)))
			if (!this.othersShown) {
				return own
			}
			// In place of the own ones while they are asked for: a face both
			// accounts have is at the same place, and two boxes on it tell
			// nothing.
			const theirs = []
			for (const other of this.others) {
				for (const face of other.faces) {
					theirs.push(stageOtherFaceOf(face, other, this.image, otherKey(face.id) === this.selectedOtherId))
				}
			}
			return theirs
		},

		stageRegions() {
			if (!this.image) {
				return []
			}
			return this.regions.map((region) => stageRegionOf(region, this.image, this.manualSearch, region.id === this.highlightedRegionId))
		},

		hint() {
			if (!this.image) {
				return ''
			}
			if (!this.analyzed) {
				return this.others.length
					? t('facerecognition', 'Click a face to see whose it is. Zoom with the mouse wheel or two fingers, and move the photo with the middle mouse button or two fingers.')
					: ''
			}
			if (this.selectedOther) {
				return ''
			}
			if (this.selectedFaces.length) {
				return t('facerecognition', 'Ctrl+click adds a face to the selection or takes it out again. Drag on the photo to mark another face.')
			}
			if (this.rect) {
				return t('facerecognition', 'Enter a name, or save without one. Drag again to draw the rectangle anew.')
			}
			const draw = this.manualSearch
				? t('facerecognition', 'Drag on the photo to mark a face, or an area with several faces to have it searched again.')
				: t('facerecognition', 'Drag on the photo to mark a face.')
			return draw + ' ' + t('facerecognition', 'Click a face to see its state, name it or ignore it; Ctrl+click selects several. Zoom with the mouse wheel or two fingers, and move the photo with the middle mouse button or two fingers.')
		},
	},

	created() {
		this.noticeTimer = null
	},

	mounted() {
		// On the window and while the key goes down to its target: before any
		// shortcut of the page behind the dialog.
		window.addEventListener('keydown', this.onStrayKeyDown, true)
		this.$refs.dialog.focus()
		this.load()
	},

	beforeUnmount() {
		window.removeEventListener('keydown', this.onStrayKeyDown, true)
		clearTimeout(this.noticeTimer)
	},

	methods: {
		close() {
			this.$emit('close', this.changed)
		},

		/**
		 * A key pressed while the focus is not in the dialog. What had the
		 * focus may be gone or disabled, like the button of what is being
		 * saved; the browser gives the focus to the page then. The key is
		 * meant for the dialog all the same, and the focus comes back to it.
		 *
		 * @param {KeyboardEvent} event the key
		 */
		onStrayKeyDown(event) {
			if (this.$refs.dialog.contains(event.target)) {
				return
			}
			event.stopPropagation()
			this.$refs.dialog.focus()
			this.onKeyDown(event)
		},

		/**
		 * Escape closes the dialog, and Tab stays in it. No key goes further
		 * than the dialog: the page behind it has shortcuts of its own.
		 *
		 * @param {KeyboardEvent} event the key
		 */
		onKeyDown(event) {
			if (event.key === 'Escape') {
				this.close()
				return
			}
			if (event.key !== 'Tab') {
				return
			}

			const focusable = [...this.$refs.dialog.querySelectorAll(FOCUSABLE)]
			const first = focusable[0]
			const last = focusable[focusable.length - 1]
			if (event.shiftKey && (document.activeElement === first || document.activeElement === this.$refs.dialog)) {
				event.preventDefault()
				last?.focus()
			} else if (!event.shiftKey && document.activeElement === last) {
				event.preventDefault()
				first?.focus()
			}
		},

		/**
		 * Reads the faces of the photo, with their state, and the regions
		 * queued on it.
		 */
		async load() {
			this.loading = true
			this.loadError = ''
			try {
				const answer = await getFacesOfFile(this.fileId)
				this.faces = answer.faces
				this.regions = answer.regions
				this.limits = answer.limits
				this.manualSearch = answer.manualSearch
				this.image = answer.image
				this.analyzed = answer.analyzed !== false
				this.others = answer.others ?? []
				this.loaded = true
				this.selectedFaceIds = this.selectedFaceIds.filter((id) => this.faces.some((face) => face.id === id))
			} catch (error) {
				console.error('The faces of the photo could not be loaded', error)
				this.loadError = errorText(error, t('facerecognition', 'The faces of this photo could not be loaded.'))
			} finally {
				this.loading = false
			}
		},

		/**
		 * Tells what was just saved over the photo, for a few seconds.
		 *
		 * @param {string} text what to tell
		 */
		showNotice(text) {
			clearTimeout(this.noticeTimer)
			this.notice = text
			this.noticeTimer = setTimeout(() => { this.notice = '' }, NOTICE_MS)
		},

		onRect(drawn) {
			this.rect = drawn
			this.selectedFaceIds = []
			this.selectedOtherId = null
			this.saveError = ''
			this.$nextTick(() => this.$refs.name?.focus())
		},

		/**
		 * Selects a face, or adds it to the faces selected or takes it out of
		 * them.
		 *
		 * @param {number} faceId the face
		 * @param {boolean} additive whether Ctrl was held
		 */
		selectFace(faceId, additive) {
			// While saving, the rectangle has to stay, to try again if it fails.
			if (this.saving) {
				return
			}
			this.rect = null
			if (isOtherKey(faceId)) {
				// One at a time, and never together with own ones: they are
				// changed in another account, if at all.
				this.selectedFaceIds = []
				this.selectedOtherId = this.selectedOtherId === faceId ? null : faceId
				this.$nextTick(() => this.$refs.otherPanel?.focusName())
				return
			}
			this.selectedOtherId = null
			if (!additive) {
				this.selectedFaceIds = [faceId]
			} else if (this.selectedFaceIds.includes(faceId)) {
				this.selectedFaceIds = this.selectedFaceIds.filter((id) => id !== faceId)
			} else {
				this.selectedFaceIds = [...this.selectedFaceIds, faceId]
			}
			if (this.selectedFaceIds.length === 1) {
				this.$nextTick(() => this.$refs.panel?.focusName())
			}
		},

		/**
		 * The faces selected were changed: tell, and read the photo again.
		 *
		 * @param {string} message what was done
		 */
		async onChanged(message) {
			this.showNotice(message)
			this.selectedFaceIds = []
			this.selectedOtherId = null
			this.changed = true
			await this.load()
		},

		/**
		 * A region was removed from the list: tell, and read the photo again.
		 *
		 * @param {string} message what was done
		 */
		async onRegionRemoved(message) {
			this.showNotice(message)
			this.highlightedRegionId = null
			await this.load()
		},

		/**
		 * Saves the rectangle as a face, and keeps the dialog open for the
		 * next one.
		 *
		 * @param {boolean} named with the name entered, or without one
		 */
		saveMarking(named) {
			const personName = named ? this.name.trim() : ''
			if (named && personName === '') {
				return
			}
			this.saveRect(async (rect) => {
				await addManualFace({ ...rect, personName })
				this.changed = true
				if (personName !== '') {
					return t('facerecognition', 'The face is saved as "{name}".', { name: personName })
				}
				return this.manualSearch
					? t('facerecognition', 'The face is saved. The recognition looks for the person on its next run.')
					: t('facerecognition', 'The face is saved without a name.')
			}, t('facerecognition', 'The face could not be saved.'))
		},

		saveRegion() {
			this.saveRect(async (rect) => {
				await addManualRegion(rect)
				return t('facerecognition', 'The area is searched for faces on the next run of the analysis.')
			}, t('facerecognition', 'The area could not be queued for a search.'))
		},

		/**
		 * Sends the rectangle drawn to the server, measured against the photo.
		 * If that fails, the rectangle stays, to try again.
		 *
		 * @param {Function} save sends it, and resolves to what to tell the user
		 * @param {string} failed what to say if it fails
		 */
		async saveRect(save, failed) {
			if (!this.rect || !this.image || this.saving) {
				return
			}
			this.saving = true
			this.saveError = ''
			try {
				this.showNotice(await save({
					fileId: this.fileId,
					x: this.rect.x,
					y: this.rect.y,
					width: this.rect.w,
					height: this.rect.h,
					imageWidth: this.image.width,
					imageHeight: this.image.height,
				}))
				this.rect = null
				this.name = ''
			} catch (error) {
				console.error(failed, error)
				this.saveError = errorText(error, failed)
				return
			} finally {
				this.saving = false
			}
			await this.load()
		},
	},
}
</script>

<!-- Not scoped: the dialog is moved to the body, and the notes, the rows of buttons and the swatches are shared with what is shown in it. -->
<style>
.facerecognition-marking {
	position: fixed;
	inset: 0;
	z-index: 10000;
	display: flex;
	align-items: center;
	justify-content: center;
}

.facerecognition-marking__backdrop {
	position: absolute;
	inset: 0;
	background: rgba(0, 0, 0, 0.6);
}

/* As large as the photo and the column beside it, with a narrow frame. */
.facerecognition-marking__dialog {
	--frame: 8px;
	--title: 34px;
	--side: 320px;
	/* The room for the photo, see FaceMarkingStage: the window, less the frame
	   around and inside the dialog and what is beside the photo, or above it. */
	--face-stage-max-width: calc(100vw - 5 * var(--frame) - var(--side));
	--face-stage-max-height: calc(100vh - 5 * var(--frame) - var(--title));
	position: relative;
	display: flex;
	flex-direction: column;
	gap: var(--frame);
	box-sizing: border-box;
	max-width: calc(100vw - 2 * var(--frame));
	max-height: calc(100vh - 2 * var(--frame));
	padding: var(--frame);
	border-radius: var(--border-radius-large, 10px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	box-shadow: 0 0 40px rgba(0, 0, 0, 0.2);
	outline: none;
}

.facerecognition-marking__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	height: var(--title);
}

.facerecognition-marking__header h2 {
	margin: 0;
	font-size: 1.15em;
	line-height: var(--title);
}

/* The buttons are placed by the rows they are in, without the margin every
   button of the page has; the type is named to outweigh the rule of the page. */
.facerecognition-marking__dialog button[type="button"] {
	margin: 0;
}

.facerecognition-marking__close {
	width: var(--title);
	height: var(--title);
	min-height: 0;
	border: none;
	background-color: transparent;
	cursor: pointer;
}

.facerecognition-marking__content {
	display: grid;
	grid-template-columns: auto var(--side);
	gap: var(--frame);
	min-height: 0;
}

.facerecognition-marking__stage {
	position: relative;
}

/* The photo stays where it is; what is beside it scrolls when it is longer. */
.facerecognition-marking__side {
	display: flex;
	flex-direction: column;
	gap: 10px;
	box-sizing: border-box;
	min-width: 0;
	max-height: var(--face-stage-max-height);
	padding: 2px 4px;
	overflow-y: auto;
}

/* On a narrow screen the photo is above the rest, and all of it scrolls. */
@media (max-width: 800px) {
	.facerecognition-marking__dialog {
		--face-stage-max-width: calc(100vw - 4 * var(--frame));
		--face-stage-max-height: 55vh;
	}

	.facerecognition-marking__content {
		grid-template-columns: minmax(0, 1fr);
		justify-items: center;
		overflow-y: auto;
	}

	.facerecognition-marking__side {
		width: 100%;
		max-height: none;
		overflow-y: visible;
	}
}

.facerecognition-marking__hint {
	margin: 0;
	font-size: 0.9em;
	color: var(--color-text-maxcontrast);
}

.facerecognition-marking__fields {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

/* A row of buttons as wide as the field above it, however many they are. */
.facerecognition-marking-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
}

.facerecognition-marking-actions button {
	flex: 1 1 auto;
}

.facerecognition-marking-note {
	margin: 0;
	padding: 6px 10px;
	border-inline-start: 4px solid var(--color-primary-element);
	border-radius: var(--border-radius, 4px);
	background: var(--color-background-hover);
	font-size: 0.9em;
}

.facerecognition-marking-note.warning {
	border-color: var(--color-warning);
}

.facerecognition-marking-note.error {
	border-color: var(--color-error);
}

/* Over the photo, so that it moves nothing while it comes and goes. Dark and
   see-through, like the labels of the faces: readable on any photo. */
.facerecognition-marking__notice {
	position: absolute;
	top: 12px;
	left: 50%;
	transform: translateX(-50%);
	max-width: calc(100% - 24px);
	padding: 8px 14px;
	border-radius: var(--border-radius-large, 10px);
	background: rgba(0, 0, 0, 0.78);
	color: #fff;
	text-align: center;
	pointer-events: none;
}

.facerecognition-marking__notice--enter-active,
.facerecognition-marking__notice--leave-active {
	transition: opacity 0.25s ease;
}

.facerecognition-marking__notice--enter-from,
.facerecognition-marking__notice--leave-to {
	opacity: 0;
}

.facerecognition-marking__legend {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 14px;
	margin: auto 0 0;
	padding: 0;
	list-style: none;
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
}

.facerecognition-marking__legend li {
	display: inline-flex;
	align-items: center;
	gap: 5px;
}

/* A box of the photo in small, see boxClasses(): the same colours and lines
   as in FaceMarkingStage. */
.facerecognition-marking-swatch {
	display: inline-block;
	flex: none;
	box-sizing: content-box;
	width: 16px;
	height: 10px;
	border: 2px solid #95a5a6;
}

.facerecognition-marking-swatch.origin-auto {
	border-color: #2ecc71;
}

.facerecognition-marking-swatch.origin-manual {
	border-color: #f1c40f;
}

.facerecognition-marking-swatch.origin-other {
	border-color: #3498db;
}

.facerecognition-marking__from {
	margin-inline-start: 12px;
	padding: 2px 8px;
	border-inline-start: 3px solid #3498db;
	font-size: 0.85em;
	font-weight: normal;
}

.facerecognition-marking__others {
	margin: 0;
	font-size: 0.9em;
}

.facerecognition-marking-swatch.clustering-pending {
	border-style: dashed;
}

.facerecognition-marking-swatch.clustering-excluded {
	border-style: dotted;
	border-width: 3px;
}

.facerecognition-marking-swatch.ignored {
	border: 1px dotted #95a5a6;
	opacity: 0.6;
}
</style>
