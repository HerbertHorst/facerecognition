<!--
  - @copyright Copyright (c) 2026 Matias De lellis <mati86dl@gmail.com>
  -
  - @license AGPL-3.0-or-later
  -->
<template>
	<div class="other-face">
		<h3>
			<i class="facerecognition-marking-swatch origin-other" />
			{{ face.personName || t('facerecognition', 'Unnamed person') }}
		</h3>
		<p class="state">
			{{ t('facerecognition', 'A face of the account of {user}, not one of yours.', { user: other.userName }) }}
		</p>

		<template v-if="other.canEdit">
			<p class="state">
				{{ t('facerecognition', '{user} lets you correct it. What you save here changes the persons of that account, for this face only.', { user: other.userName }) }}
			</p>
			<AutocompleteInput ref="name"
				:value="editName"
				:placeholder="t('facerecognition', 'Name')"
				:title="t('facerecognition', 'Name')"
				@update:value="editName = $event"
				@submit="saveName"
				@cancel="$emit('cancel')" />
		</template>
		<p v-else-if="other.reason === 'read_only'" class="state">
			{{ t('facerecognition', 'You cannot correct it, since you are not allowed to change this photo.') }}
		</p>
		<p v-else class="state">
			{{ t('facerecognition', 'You cannot correct it. {user} can allow that in the personal settings, under "Shared photos".', { user: other.userName }) }}
		</p>

		<p v-if="error" class="facerecognition-marking-note error" role="alert">
			{{ error }}
		</p>

		<div class="facerecognition-marking-actions">
			<button type="button" @click="$emit('cancel')">
				{{ t('facerecognition', 'Cancel') }}
			</button>
			<button v-if="other.canEdit && face.personName"
				type="button"
				:disabled="saving"
				:title="t('facerecognition', 'The face is nobody in that account then, until it is named again.')"
				@click="takeNameAway">
				{{ t('facerecognition', 'Not this person') }}
			</button>
			<button v-if="other.canEdit"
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
import { translate as t } from '@nextcloud/l10n'

import AutocompleteInput from './AutocompleteInput.vue'
import { nameFaceOfOther } from '../services/FacesService.js'
import { errorText } from '../services/faceMarking.js'

/**
 * A face another account has on the photo: whose it is, and, when that
 * account allows it and the photo can be changed, who it is there. Only
 * that face is changed, never the person it was.
 */
export default {
	name: 'OtherFacePanel',

	components: {
		AutocompleteInput,
	},

	props: {
		/** The face, as the server gives it among the faces of the others */
		face: {
			type: Object,
			required: true,
		},
		/** The account it belongs to: user, userName, canEdit, reason */
		other: {
			type: Object,
			required: true,
		},
	},

	emits: [
		/** Something was changed on the server; the text says what, for the user */
		'done',
		'cancel',
	],

	setup() {
		return { t }
	},

	data() {
		return {
			editName: '',
			saving: false,
			error: '',
		}
	},

	computed: {
		target() {
			return this.editName.trim()
		},

		canSaveName() {
			return this.other.canEdit && !this.saving && this.target !== '' && this.target !== (this.face.personName ?? '')
		},
	},

	watch: {
		'face.id': {
			immediate: true,
			handler() {
				this.editName = this.face.personName ?? ''
				this.error = ''
			},
		},
	},

	methods: {
		/** Puts the cursor in the name field, when there is one. */
		focusName() {
			this.$nextTick(() => this.$refs.name?.focus())
		},

		saveName() {
			if (!this.canSaveName) {
				return
			}
			const name = this.target
			this.run(async () => {
				await nameFaceOfOther(this.face.id, name)
				return t('facerecognition', 'The face is "{name}" now, in the account of {user}.', { name, user: this.other.userName })
			})
		},

		takeNameAway() {
			this.run(async () => {
				await nameFaceOfOther(this.face.id, '')
				return t('facerecognition', 'The face has no name any more, in the account of {user}.', { user: this.other.userName })
			})
		},

		/**
		 * @param {Function} change does it, and resolves to what to tell the user
		 */
		async run(change) {
			if (this.saving) {
				return
			}
			this.saving = true
			this.error = ''
			try {
				this.$emit('done', await change())
			} catch (error) {
				console.error('The face of the other account could not be changed', error)
				this.error = error?.response?.status === 403
					? t('facerecognition', 'You are not allowed to correct this face any more.')
					: errorText(error, t('facerecognition', 'The name could not be saved.'))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.other-face {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.other-face h3 {
	display: flex;
	align-items: center;
	gap: 6px;
	margin: 0;
	font-size: 1em;
	font-weight: bold;
}

.other-face p {
	margin: 0;
}

.other-face .state {
	font-size: 0.9em;
}
</style>
