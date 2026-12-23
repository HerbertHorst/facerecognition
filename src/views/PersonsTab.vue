<!--
  - @copyright Copyright (c) 2020-2026 Matias De lellis <mati86dl@gmail.com>
  -
  - @author Matias De lellis <mati86dl@gmail.com>
  -
  - @license GNU AGPL version 3 or any later version
  -
  - This program is free software: you can redistribute it and/or modify
  - it under the terms of the GNU Affero General Public License as
  - published by the Free Software Foundation, either version 3 of the
  - License, or (at your option) any later version.
  -
  - This program is distributed in the hope that it will be useful,
  - but WITHOUT ANY WARRANTY; without even the implied warranty of
  - MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
  - GNU Affero General Public License for more details.
  -
  - You should have received a copy of the GNU Affero General Public License
  - along with this program.  If not, see <http://www.gnu.org/licenses/>.
  -
  -->
<template>
	<div :class="{ 'icon-loading': loading }">
		<div v-if="error" class="emptycontent">
			<div class="icon icon-error" />
			<p>{{ error }}</p>
		</div>
		<div v-else-if="!isEnabledByUser && !loading" class='emptycontent'>
			<div class='icon icon-contacts-dark'/>
			<h5>{{ t('facerecognition', 'Facial recognition is disabled') }}</h5>
			<p><span v-html="settingsUrl"></span></p>
		</div>
		<div v-else-if="!isParentEnabled && !loading" class="emptycontent">
			<div class="icon icon-contacts-dark"/>
			<p>{{ t('facerecognition', 'Facial recognition is disabled for this folder') }}</p>
		</div>
		<div v-else-if="!isAllowedFile && isShared && !loading" class="shared-photo">
			<template v-for="other in others" :key="other.user">
				<h5 class="shared-photo__account">{{ t('facerecognition', 'Persons of {user}', { user: other.userName }) }}</h5>
				<ul class="faces-list">
					<li v-for="person in other.persons" :key="person.face_id" class="face-entry">
						<img class="face-preview" :src="person.thumb_url" width="48" height="48">
						<span class="face-name" :class="{ 'unknown-name': !person.name }">{{ person.name || t('facerecognition', 'Unnamed person') }}</span>
					</li>
				</ul>
			</template>
			<p class="shared-photo__note">
				{{ t('facerecognition', 'This photo is shared with you. Its faces are managed by the account that shares it.') }}
				<span v-html="sharedSettingsUrl" />
			</p>
		</div>
		<div v-else-if="!isAllowedFile && !loading" class="emptycontent">
			<div class="icon icon-contacts-dark"/>
			<p>{{ t('facerecognition', 'The type of storage is not supported to analyze your photos') }}</p>
		</div>
		<div v-else-if="isProcessed">
			<template v-if="this.knownPersons.length > 0">
				<ul class='faces-list'>
					<PersonRow v-for="person in this.knownPersons"
						:key="person.cluster_id"
						:person="person"
					/>
				</ul>
			</template>
			<template v-if="this.unknownPersons.length > 0">
				<ul class='faces-list'>
					<PersonRow v-for="person in this.unknownPersons"
						:key="person.cluster_id"
						:person="person"
					/>
				</ul>
			</template>
			<template v-if="!this.knownPersons.length && !this.unknownPersons.length">
				<div class='emptycontent'>
					<div class='icon icon-contacts-dark'/>
					<p>{{ t('facerecognition', 'No people found') }}</p>
				</div>
			</template>
		</div>
		<div v-else-if="!isProcessed && !isDirectory && !loading" class='emptycontent'>
			<div class='icon icon-contacts-dark'/>
			<h5>{{ t('facerecognition', 'This image is not yet analyzed') }}</h5>
			<p><span>{{ t('facerecognition', 'Please, be patient') }}</span></p>
		</div>
		<div v-else-if="isDirectory" class='emptycontent'>
			<div class='icon icon-contacts-dark'/>
			<p>
				<input class='checkbox' id='searchPersonsToggle' :checked='isChildrensEnabled' type='checkbox' @change="enableDirectoryCheck($event)"/>
				<label for='searchPersonsToggle'>{{ t('facerecognition', 'Search for persons in the photos of this directory') }}</label>
			</p>
			<p><span>{{ t('facerecognition', 'Photos that are not in the gallery are also ignored') }}</span></p>
			<p><span v-html="faqUrl"></span></p>
		</div>
		<p v-if="canMarkFaces" class="mark-faces">
			<button ref="markFaces" type="button" @click="marking = true">
				{{ onlyShared ? t('facerecognition', 'Show the faces on the photo') : t('facerecognition', 'Mark faces') }}
			</button>
		</p>
		<FaceMarkingDialog v-if="marking"
			:file-id="node.fileid"
			:etag="node.attributes?.etag ?? ''"
			@close="onMarkingClosed" />
	</div>
</template>
<script>

import { defineAsyncComponent } from 'vue'
import { translate as t, translatePlural as n } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import Axios from '@nextcloud/axios'
import { subscribe, unsubscribe } from '@nextcloud/event-bus'

import PersonRow from './PersonRow.vue'

export default {

	name: 'PersonsTab',

	components: {
		PersonRow,
		// Only loaded when the user opens it.
		FaceMarkingDialog: defineAsyncComponent(() => import('../components/FaceMarkingDialog.vue')),
	},

	props: {
		/** The current node the sidebar was opened for. */
		node: {
			type: Object,
			required: true,
		},
		/** The folder currently shown in the files app (if any). */
		folder: {
			type: Object,
			default: null,
		},
		/** The currently active view. */
		view: {
			type: Object,
			default: null,
		},
		/** Whether this tab is the active one. */
		active: {
			type: Boolean,
			default: false,
		},
	},

	emits: [],

	setup() {
		return { t, n }
	},

	data() {
		return {
			error: '',
			loading: true,
			isEnabledByUser: false,
			isAllowedFile: false,
			/** Whether the photo is shared by another account */
			isShared: false,
			/** The persons the other accounts have on the photo, account by account */
			others: [],
			isParentEnabled: false,
			isProcessed: false,
			isDirectory: false,
			knownPersons: [],
			unknownPersons: [],
			isChildrensEnabled: false,
			/** Whether the dialog to mark faces on the photo is open */
			marking: false,
		}
	},

	computed: {
		settingsUrl() {
			return t('facerecognition', 'Open <a target="_blank" href="{settingsLink}">settings ↗</a> to enable it', { settingsLink: generateUrl('settings/user/facerecognition') })
		},
		faqUrl() {
			return t('facerecognition', 'See <a target="_blank" href="{docsLink}">documentation ↗</a>.', { docsLink: 'https://github.com/matiasdelellis/facerecognition/wiki/FAQ' })
		},
		sharedSettingsUrl() {
			return t('facerecognition', 'To name and correct them yourself, switch that on in the <a target="_blank" href="{settingsLink}">settings ↗</a>.', { settingsLink: generateUrl('settings/user/facerecognition') })
		},
		/** A photo that is shared and not analyzed for this account: only the faces of the others are there. */
		onlyShared() {
			return !this.isAllowedFile && this.isShared
		},
		/**
		 * Faces can be marked on a photo the analysis takes, analyzed or not.
		 * On a photo that is only shared, the dialog shows the faces of the
		 * other accounts, when there are any.
		 */
		canMarkFaces() {
			return !this.loading && !this.error && !this.isDirectory
				&& this.isEnabledByUser && this.isParentEnabled
				&& (this.isAllowedFile || (this.isShared && this.others.length > 0))
				&& !!this.node?.mime?.startsWith('image/')
		},
	},

	watch: {
		// The new sidebar passes a new `node` whenever the user opens a
		// different file or folder, so we re-fetch on that.
		node: {
			immediate: true,
			handler(newNode) {
				if (newNode) {
					this.resetState()
					this.getFacesInfo()
				}
			},
		},
	},

	mounted() {
		subscribe('facerecognition:person:updated', this.handlePersonUpdate)
	},

	beforeUnmount() {
		unsubscribe('facerecognition:person:updated', this.handlePersonUpdate)
	},

	methods: {
		handlePersonUpdate() {
			this.getFacesInfo()
		},

		/**
		 * @param {boolean} changed whether anything was changed in the dialog
		 */
		async onMarkingClosed(changed) {
			this.marking = false
			if (changed) {
				await this.getFacesInfo()
			}
			this.$nextTick(() => this.$refs.markFaces?.focus())
		},

		resetState() {
			this.loading = true
			this.error = ''
			this.isProcessed = false
			this.isShared = false
			this.others = []
			this.knownPersons = []
			this.unknownPersons = []
			this.marking = false
		},

		async getFacesInfo() {
			const node = this.node
			if (!node) return

			const isDirectory = node.type === 'folder'
			const infoUrl = generateUrl('/apps/facerecognition/' + (isDirectory ? 'folder' : 'file'))

			try {
				this.loading = true
				const response = await Axios.get(infoUrl, {
					params: { fullpath: node.path },
				})
				this.processFacesData(response.data, isDirectory)
				this.loading = false
			} catch (error) {
				this.error = error?.response?.data?.message || error?.message || ''
				this.loading = false
				console.error('Error loading info of image', error)
			}
		},

		async enableDirectoryCheck(event) {
			const isEnabled = event.target.checked
			const infoUrl = generateUrl('/apps/facerecognition/folder')
			try {
				const response = await Axios.put(infoUrl, {
					fullpath: this.node.path,
					detection: isEnabled,
				})
				this.processFacesData(response.data, true)
			} catch (error) {
				console.error('Error enabling/disabling directory', error)
			}
		},

		processFacesData(data, isDirectory) {
			this.isDirectory = isDirectory
			this.isEnabledByUser = data.enabled
			this.isAllowedFile = data.is_allowed
			this.isParentEnabled = data.parent_detection
			this.isShared = !isDirectory && !!data.is_shared
			this.others = isDirectory ? [] : (data.others ?? [])
			this.isProcessed = isDirectory ? false : data.is_processed
			this.isChildrensEnabled = !isDirectory ? false : data.descendant_detection
			this.knownPersons = []
			this.unknownPersons = []

			if (!data.enabled) {
				return
			}

			if (!isDirectory) {
				data.persons.forEach((person) => {
					// A face the user ignored is nobody.
					if (!person.cluster_visible) {
						return
					}
					if (person.name != null) {
						this.knownPersons.push(person)
					} else {
						this.unknownPersons.push(person)
					}
				})
				this.knownPersons = this.knownPersons.sort((a, b) => {
					if (a.name > b.name) return 1
					if (a.name < b.name) return -1
					return 0
				})
			}
		},
	},
}
</script>

<style scoped>

.faces-list {
	padding: 10px 0 15px;
}

.mark-faces {
	text-align: center;
}

.shared-photo__account {
	margin: 10px 0 0;
	font-weight: bold;
}

.shared-photo__note {
	margin: 0 0 12px;
	color: var(--color-text-maxcontrast);
}

.shared-photo__note :deep(a) {
	text-decoration: underline;
}

.face-entry {
	display: flex;
	align-items: center;
	margin-bottom: 8px;
}

.face-name {
	width: 100%;
	padding: 8px;
}

.unknown-name {
	opacity: .7;
}

.face-preview {
	background-color: rgba(210, 210, 210, .75);
	border-radius: 50%;
	height: 48px;
	width: 48px;
}

.face-preview.unknown-name:hover {
	opacity: 1;
}

.icon-action {
	min-width: 36px;
	min-height: 36px;
	border-radius: 18px;
	opacity: 0.7;
}

.icon-action:hover {
	opacity: 1;
	background-color: rgba(127,127,127,.25) !important;
}

</style>
