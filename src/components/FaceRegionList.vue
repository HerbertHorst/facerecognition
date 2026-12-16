<!--
  - @copyright Copyright (c) 2026 Matias De lellis <mati86dl@gmail.com>
  -
  - @license AGPL-3.0-or-later
  -->
<template>
	<div class="face-regions">
		<h3>{{ t('facerecognition', 'Searched areas') }}</h3>
		<ul>
			<li v-for="region in regions"
				:key="region.id"
				@mouseenter="$emit('highlight', region.id)"
				@mouseleave="$emit('highlight', null)"
				@focusin="$emit('highlight', region.id)"
				@focusout="$emit('highlight', null)">
				<span class="text">{{ regionText(region, manualSearch) }}</span>
				<button type="button"
					:class="{ error: confirming === region.id }"
					:title="removeTitle(region)"
					:disabled="removing"
					@click="remove(region)">
					{{ confirming === region.id ? t('facerecognition', 'Really remove') : t('facerecognition', 'Remove') }}
				</button>
			</li>
		</ul>
		<p v-if="error" class="facerecognition-marking-note error" role="alert">
			{{ error }}
		</p>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'

import { deleteRegions } from '../services/FacesService.js'
import { errorText, regionText } from '../services/faceMarking.js'

/**
 * The regions of the photo drawn to be searched, with what came of each, and
 * removing one of them. The pointer on an entry shows its region on the photo.
 */
export default {
	name: 'FaceRegionList',

	props: {
		regions: {
			type: Array,
			required: true,
		},
		/** Whether the administrator enabled the search of marked regions */
		manualSearch: {
			type: Boolean,
			default: false,
		},
	},

	emits: [
		/** The region to show on the photo, or null for none */
		'highlight',
		/** A region was removed; the text says so, for the user */
		'done',
	],

	setup() {
		return { t, regionText }
	},

	data() {
		return {
			/** The region whose button was clicked once, and waits for the click that confirms it */
			confirming: null,
			removing: false,
			error: '',
		}
	},

	methods: {
		removeTitle(region) {
			return region.state === 'pending'
				? t('facerecognition', 'Remove this area; it is not searched then')
				: t('facerecognition', 'Remove this area; the faces found in it stay')
		},

		/**
		 * Removes a region, on the second click: the first one asks.
		 *
		 * @param {object} region the region
		 */
		async remove(region) {
			if (this.removing) {
				return
			}
			if (this.confirming !== region.id) {
				this.confirming = region.id
				return
			}

			this.removing = true
			this.error = ''
			try {
				await deleteRegions([region.id])
				this.$emit('highlight', null)
				this.$emit('done', region.state === 'pending'
					? t('facerecognition', 'Area removed. It is not searched.')
					: t('facerecognition', 'Area removed. The faces found in it stay.'))
			} catch (error) {
				console.error('The region could not be removed', error)
				this.error = errorText(error, t('facerecognition', 'The area could not be removed.'))
			} finally {
				this.removing = false
				this.confirming = null
			}
		},
	},
}
</script>

<style scoped>
.face-regions h3 {
	margin: 0 0 2px;
	font-size: 1em;
	font-weight: bold;
}

.face-regions ul {
	margin: 0;
	padding: 0;
	list-style: none;
}

/* The text starts where the heading does; what shows the entry the pointer is on reaches a little further. */
.face-regions li {
	display: flex;
	align-items: center;
	gap: 6px;
	margin: 0 -4px;
	padding: 2px 4px;
	border-radius: var(--border-radius, 4px);
}

.face-regions button {
	flex: none;
}

.face-regions li:hover,
.face-regions li:focus-within {
	background: var(--color-background-hover);
}

.face-regions .text {
	flex: 1;
	font-size: 0.9em;
}
</style>
