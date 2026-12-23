<!--
  - @copyright Copyright (c) 2026 Matias De lellis <mati86dl@gmail.com>
  -
  - @license AGPL-3.0-or-later
  -->
<template>
	<div class="face-selection">
		<!-- One face -->
		<template v-if="face">
			<h3>
				<i class="facerecognition-marking-swatch" :class="boxClasses(face)" />
				{{ nameOf(face) }}
			</h3>
			<p v-for="(sentence, index) in sentences" :key="index" class="state">
				{{ sentence }}
			</p>

			<template v-if="canEditName">
				<p v-if="suggestion" class="suggestion">
					<button type="button"
						:disabled="saving"
						:title="t('facerecognition', '{user} named the face at this place of the photo. Click to give it that name in your account too.', { user: suggestion.userName })"
						@click="takeSuggestion">
						{{ t('facerecognition', '"{name}", as {user} says', { name: suggestion.name, user: suggestion.userName }) }}
					</button>
				</p>
				<AutocompleteInput ref="name"
					:value="editName"
					:placeholder="t('facerecognition', 'Name')"
					:title="t('facerecognition', 'Name')"
					@update:value="editName = $event"
					@submit="saveName"
					@cancel="$emit('cancel')" />
				<p v-if="face.clusterSize !== null" class="state">
					{{ n('facerecognition', 'Its group has {count} face.', 'Its group has {count} faces.', face.clusterSize, { count: face.clusterSize }) }}
				</p>
				<p v-if="canMoveGroup">
					<input id="facerecognition-whole-group"
						v-model="wholeGroup"
						class="checkbox"
						type="checkbox">
					<label for="facerecognition-whole-group">{{ t('facerecognition', 'Give the name to the whole group') }}</label>
				</p>
			</template>
		</template>

		<!-- Several faces, picked with Ctrl+click -->
		<template v-else>
			<h3>{{ n('facerecognition', '{count} face selected', '{count} faces selected', faces.length, { count: faces.length }) }}</h3>
			<p v-if="!canDelete" class="state">
				{{ t('facerecognition', 'Faces found by the analysis cannot be deleted, since the next analysis of the photo would find them again. They can be ignored.') }}
			</p>
		</template>

		<p v-if="canIgnore && faces.length > 1" class="state">
			{{ t('facerecognition', 'Ignored faces stay on the photo, faintly, but they are nobody: they are not shown among the people, and the recognition leaves them alone.') }}
		</p>

		<p v-if="error" class="facerecognition-marking-note error" role="alert">
			{{ error }}
		</p>

		<div class="facerecognition-marking-actions">
			<button type="button" @click="$emit('cancel')">
				{{ t('facerecognition', 'Cancel') }}
			</button>
			<button v-if="canDelete"
				type="button"
				:class="{ error: confirmDelete }"
				:disabled="saving"
				@click="remove">
				{{ deleteLabel }}
			</button>
			<button v-if="canSearchAgain"
				type="button"
				:disabled="saving"
				@click="searchAgain">
				{{ t('facerecognition', 'Search again') }}
			</button>
			<button v-if="canUnignore"
				type="button"
				:disabled="saving"
				@click="unignore">
				{{ t('facerecognition', 'Stop ignoring') }}
			</button>
			<button v-else-if="canIgnore"
				type="button"
				:disabled="saving"
				@click="ignore">
				{{ t('facerecognition', 'Ignore') }}
			</button>
			<button v-if="canEditName"
				type="button"
				class="primary"
				:disabled="!canSaveName"
				@click="saveName">
				{{ t('facerecognition', 'Save') }}
			</button>
		</div>
	</div>
</template>

<script>
import { translate as t, translatePlural as n } from '@nextcloud/l10n'

import AutocompleteInput from './AutocompleteInput.vue'
import {
	assignCluster,
	deleteFaces,
	ignoreFaces,
	nameFace,
	searchFacesAgain,
	unignoreFaces,
} from '../services/FacesService.js'
import { boxClasses, canDelete, canSearchAgain, describe, errorText, nameOf } from '../services/faceMarking.js'

/**
 * The faces selected on the photo: what one of them is, and naming it; and for
 * one or several, deleting them, ignoring them or asking for their search
 * again. What is done here is told with 'done', and the dialog then reads the
 * faces of the photo again.
 */
export default {
	name: 'FaceSelectionPanel',

	components: {
		AutocompleteInput,
	},

	props: {
		/** The faces selected, at least one */
		faces: {
			type: Array,
			required: true,
		},
		/** The minimums of the clustering */
		limits: {
			type: Object,
			required: true,
		},
		/** Whether the administrator enabled the search of marked regions */
		manualSearch: {
			type: Boolean,
			default: false,
		},
	},

	emits: [
		/** Something was changed on the server; the text says what, for the user */
		'done',
		'cancel',
	],

	setup() {
		return { t, n, boxClasses, nameOf }
	},

	data() {
		return {
			editName: '',
			wholeGroup: false,
			/** Delete was clicked once, and waits for the click that confirms it */
			confirmDelete: false,
			saving: false,
			error: '',
		}
	},

	computed: {
		/** The one face selected, or null when there are several. */
		face() {
			return this.faces.length === 1 ? this.faces[0] : null
		},

		/** Which faces are selected, so that a change of the selection starts afresh */
		selection() {
			return this.faces.map((face) => face.id).join(',')
		},

		sentences() {
			return describe(this.face, this.limits, this.manualSearch)
		},

		/** An ignored face is nobody: it has to be taken back before it gets a name. */
		canEditName() {
			return !!this.face && !this.face.ignored
		},

		/** Naming the whole group is offered when there is more in it than this face. */
		canMoveGroup() {
			return this.canEditName && this.face.clusterSize > 1
		},

		target() {
			return this.editName.trim()
		},

		/** The name another account gave to this face, while it has none here. */
		suggestion() {
			return this.canEditName && !this.face.personName ? (this.face.suggestion ?? null) : null
		},

		canSaveName() {
			return this.canEditName && !this.saving && this.target !== '' && this.target !== (this.face.personName ?? '')
		},

		/** Only what was put there by hand can be deleted, and all of the selection or nothing. */
		canDelete() {
			return this.faces.every(canDelete)
		},

		canIgnore() {
			return this.faces.some((face) => !face.ignored)
		},

		canUnignore() {
			return this.faces.every((face) => face.ignored)
		},

		canSearchAgain() {
			return this.manualSearch && this.faces.every(canSearchAgain)
		},

		deleteLabel() {
			const count = this.faces.length
			return this.confirmDelete
				? n('facerecognition', 'Really delete {count} face', 'Really delete {count} faces', count, { count })
				: t('facerecognition', 'Delete')
		},
	},

	watch: {
		selection: {
			immediate: true,
			handler() {
				// A single face can be named, and the field starts with its name.
				this.editName = this.face?.personName ?? ''
				// Only this face, unless the user says otherwise.
				this.wholeGroup = false
				this.confirmDelete = false
				this.error = ''
			},
		},
	},

	methods: {
		/** Puts the cursor in the name field, when there is one. */
		focusName() {
			this.$nextTick(() => this.$refs.name?.focus())
		},

		ids() {
			return this.faces.map((face) => face.id)
		},

		/** Gives the face the name another account proposes. */
		takeSuggestion() {
			this.editName = this.suggestion.name
			this.saveName()
		},

		saveName() {
			if (!this.canSaveName) {
				return
			}
			const face = this.face
			const name = this.target
			const moveGroup = this.wholeGroup && this.canMoveGroup

			this.run(async () => {
				if (face.cluster === null) {
					await nameFace(face.id, name)
				} else {
					await assignCluster(face.cluster, name, moveGroup ? undefined : face.id)
				}
				return moveGroup
					? t('facerecognition', 'The group is "{name}" now.', { name })
					: t('facerecognition', 'The face is "{name}" now.', { name })
			}, t('facerecognition', 'The name could not be saved.'))
		},

		/** Deletes the faces, on the second click: the first one asks. */
		remove() {
			if (!this.confirmDelete) {
				this.confirmDelete = true
				return
			}
			this.run(async () => {
				const count = (await deleteFaces(this.ids())).faceIds.length
				return n('facerecognition', '{count} face deleted.', '{count} faces deleted.', count, { count })
			}, t('facerecognition', 'The faces could not be deleted.'))
		},

		ignore() {
			this.run(async () => {
				const count = (await ignoreFaces(this.ids())).faceIds.length
				return n('facerecognition', '{count} face ignored.', '{count} faces ignored.', count, { count })
			}, t('facerecognition', 'The faces could not be ignored.'))
		},

		unignore() {
			this.run(async () => {
				const count = (await unignoreFaces(this.ids())).faceIds.length
				return n('facerecognition',
					'{count} face is not ignored any more. The recognition places it on its next run.',
					'{count} faces are not ignored any more. The recognition places them on its next run.',
					count, { count })
			}, t('facerecognition', 'The faces could not be changed.'))
		},

		searchAgain() {
			this.run(async () => {
				const count = (await searchFacesAgain(this.ids())).faceIds.length
				return n('facerecognition',
					'{count} marking is searched again on the next run of the analysis.',
					'{count} markings are searched again on the next run of the analysis.',
					count, { count })
			}, t('facerecognition', 'The search could not be asked for again.'))
		},

		/**
		 * Runs a change on the server, and tells the dialog what came of it.
		 * On a failure the selection stays, to try again.
		 *
		 * @param {Function} change does it, and resolves to what to tell the user
		 * @param {string} failed what to say if it fails
		 */
		async run(change, failed) {
			if (this.saving) {
				return
			}
			this.saving = true
			this.error = ''
			try {
				this.$emit('done', await change())
			} catch (error) {
				console.error(failed, error)
				this.error = errorText(error, failed)
			} finally {
				this.saving = false
				this.confirmDelete = false
			}
		},
	},
}
</script>

<style scoped>
.face-selection {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.face-selection h3 {
	display: flex;
	align-items: center;
	gap: 6px;
	margin: 0;
	font-size: 1em;
	font-weight: bold;
}

.face-selection p {
	margin: 0;
}

.face-selection .state {
	font-size: 0.9em;
}

.face-selection .suggestion button {
	width: 100%;
	text-align: start;
}
</style>
