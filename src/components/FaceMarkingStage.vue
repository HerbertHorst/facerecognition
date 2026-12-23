<!--
  - @copyright Copyright (c) 2026 Matias De lellis <mati86dl@gmail.com>
  -
  - @license AGPL-3.0-or-later
  -->
<template>
	<div class="face-marking-stage" :style="{ '--ratio': ratio }">
		<div ref="viewport"
			class="viewport"
			:class="{ 'can-draw': drawingEnabled, panning: !!pan }"
			tabindex="0"
			:aria-label="t('facerecognition', 'Photo. Use the arrow keys to move it and + or - to zoom.')"
			@pointerdown="onPointerDown"
			@pointermove="onPointerMove"
			@pointerup="onPointerUp"
			@pointercancel="onPointerUp"
			@wheel.prevent="onWheel"
			@keydown="onKeyDown"
			@auxclick.prevent
			@contextmenu.prevent>
			<div class="content" :style="contentStyle">
				<img ref="image"
					class="photo"
					:src="src"
					alt=""
					draggable="false"
					@load="onLoad"
					@error="$emit('image-error')">

				<div v-for="region in regions"
					:key="`region-${region.id}`"
					class="region-box"
					:class="region.classes"
					:style="toCss(region.rect)"
					:title="region.title" />

				<div v-for="face in faces"
					:key="face.id"
					class="face-box existing"
					:class="face.classes"
					:style="toCss(face.rect)"
					:title="face.title"
					tabindex="0"
					role="button"
					:aria-label="face.title"
					@click.stop="select(face.id, $event)"
					@keydown.enter.prevent.stop="select(face.id, $event)"
					@keydown.space.prevent.stop="select(face.id, $event)">
					<span v-if="face.label" class="label">{{ face.label }}</span>
				</div>

				<div v-if="shownRect" class="face-box drawing" :style="toCss(shownRect)" />
			</div>
		</div>

		<!-- On the photo, but not in what is zoomed: they stay where they are. -->
		<div class="zoom-controls">
			<button type="button"
				:aria-label="t('facerecognition', 'Zoom out')"
				:title="t('facerecognition', 'Zoom out')"
				:disabled="scale <= minScale"
				@click="zoomBy(1 / zoomStep)">
				−
			</button>
			<button type="button"
				:aria-label="t('facerecognition', 'Zoom in')"
				:title="t('facerecognition', 'Zoom in')"
				:disabled="scale >= maxScale"
				@click="zoomBy(zoomStep)">
				+
			</button>
			<button type="button"
				:title="t('facerecognition', 'Show the whole photo')"
				:disabled="scale === minScale"
				@click="resetView">
				{{ t('facerecognition', 'Fit') }}
			</button>
		</div>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'

import { rectFromPoints, toCss } from '../services/faceMarking.js'

/** The shape of the stage until the photo is there, as width by height */
const DEFAULT_RATIO = 3 / 2
const MIN_SCALE = 1
const MAX_SCALE = 8
const ZOOM_STEP = 1.5
/** Below this share of the photo a drag is a click, and draws nothing */
const MIN_DRAWN = 0.01

/**
 * A photo to mark faces on: one pointer draws a rectangle, and the photo can
 * be zoomed and moved without switching modes. Two fingers move and zoom, and
 * so do the mouse wheel and the middle mouse button; the primary button and a
 * single finger always draw.
 *
 * Everything drawn on the photo is placed in fractions of it, inside the
 * element that is zoomed, so the boxes stay on their faces at any zoom, and a
 * rectangle is measured against what is shown, wherever the photo was moved.
 */
export default {
	name: 'FaceMarkingStage',

	props: {
		src: {
			type: String,
			required: true,
		},
		/** The faces of the photo, see stageFaceOf() */
		faces: {
			type: Array,
			default: () => [],
		},
		/** The regions of the photo, see stageRegionOf() */
		regions: {
			type: Array,
			default: () => [],
		},
		/** The rectangle drawn, in fractions of the photo */
		rect: {
			type: Object,
			default: null,
		},
		drawingEnabled: {
			type: Boolean,
			default: true,
		},
	},

	emits: [
		'update:rect',
		/** A face was clicked; with Ctrl (Cmd on a Mac) it is added to the ones selected, or taken out */
		'select',
		'image-error',
	],

	setup() {
		return { t, toCss, minScale: MIN_SCALE, maxScale: MAX_SCALE, zoomStep: ZOOM_STEP }
	},

	data() {
		return {
			/** The width of the photo by its height: the stage takes its shape */
			ratio: DEFAULT_RATIO,
			scale: MIN_SCALE,
			tx: 0,
			ty: 0,
			/**
			 * The rectangle being drawn, shown here while the pointer moves
			 * and only reported when it is let go: the dialog shows its
			 * fields for a reported one.
			 */
			draw: null,
			/** The photo being moved with the middle mouse button */
			pan: null,
		}
	},

	computed: {
		/** While drawing, the rectangle being drawn; otherwise the one there is. */
		shownRect() {
			return this.draw?.current ?? this.rect
		},

		contentStyle() {
			return {
				transform: `translate(${this.tx}px, ${this.ty}px) scale(${this.scale})`,
				// A pixel of the screen, for what is drawn on the photo: the
				// lines and the labels stay as they are at any zoom.
				'--px': `${1 / this.scale}px`,
			}
		},
	},

	watch: {
		src() {
			this.resetView()
		},
	},

	created() {
		/** Where the pointers on the photo are, to tell one finger from two */
		this.pointers = new Map()
		/** What the photo was when a second finger came down */
		this.gesture = null
	},

	methods: {
		select(faceId, event) {
			this.$emit('select', faceId, event.ctrlKey || event.metaKey)
		},

		onLoad() {
			const { naturalWidth, naturalHeight } = this.$refs.image
			if (naturalWidth && naturalHeight) {
				this.ratio = naturalWidth / naturalHeight
			}
			this.resetView()
		},

		resetView() {
			this.scale = MIN_SCALE
			this.tx = 0
			this.ty = 0
		},

		/**
		 * A point of the screen as fractions of the photo as it is shown now.
		 *
		 * @param {PointerEvent} event where
		 */
		photoPoint(event) {
			const box = this.$refs.image.getBoundingClientRect()
			if (!box.width || !box.height) {
				return null
			}
			return {
				x: Math.max(0, Math.min(1, (event.clientX - box.left) / box.width)),
				y: Math.max(0, Math.min(1, (event.clientY - box.top) / box.height)),
			}
		},

		/**
		 * A point of the screen in pixels of the viewport.
		 *
		 * @param {{clientX: number, clientY: number}} point where
		 */
		viewportPoint(point) {
			const box = this.$refs.viewport.getBoundingClientRect()
			return { x: point.clientX - box.left, y: point.clientY - box.top }
		},

		/**
		 * Moves the photo, but never so far that its edge leaves the viewport.
		 *
		 * @param {number} x the offset to the right
		 * @param {number} y the offset downwards
		 */
		moveTo(x, y) {
			const { clientWidth, clientHeight } = this.$refs.viewport
			this.tx = Math.min(0, Math.max(clientWidth - clientWidth * this.scale, x))
			this.ty = Math.min(0, Math.max(clientHeight - clientHeight * this.scale, y))
		},

		/**
		 * Zooms so that the point of the photo under `at` stays where it is.
		 *
		 * @param {number} scale the zoom wanted
		 * @param {{x: number, y: number}} at a point of the viewport
		 * @param {{x: number, y: number}} [anchor] the point of the photo to keep there
		 */
		zoomAround(scale, at, anchor) {
			anchor = anchor ?? { x: (at.x - this.tx) / this.scale, y: (at.y - this.ty) / this.scale }
			this.scale = Math.max(MIN_SCALE, Math.min(MAX_SCALE, scale))
			this.moveTo(at.x - anchor.x * this.scale, at.y - anchor.y * this.scale)
		},

		zoomBy(factor) {
			const { clientWidth, clientHeight } = this.$refs.viewport
			this.zoomAround(this.scale * factor, { x: clientWidth / 2, y: clientHeight / 2 })
		},

		onWheel(event) {
			this.zoomAround(this.scale * Math.exp(-event.deltaY * 0.0015), this.viewportPoint(event))
		},

		/**
		 * The arrow keys move the photo, and + and - zoom it, for those
		 * without a pointer.
		 *
		 * @param {KeyboardEvent} event the key
		 */
		onKeyDown(event) {
			const step = Math.max(20, Math.round(this.$refs.viewport.clientWidth / 10))
			switch (event.key) {
			case 'ArrowLeft':
				this.moveTo(this.tx + step, this.ty)
				break
			case 'ArrowRight':
				this.moveTo(this.tx - step, this.ty)
				break
			case 'ArrowUp':
				this.moveTo(this.tx, this.ty + step)
				break
			case 'ArrowDown':
				this.moveTo(this.tx, this.ty - step)
				break
			case '+':
			case '=':
				this.zoomBy(ZOOM_STEP)
				break
			case '-':
				this.zoomBy(1 / ZOOM_STEP)
				break
			case '0':
				this.resetView()
				break
			default:
				return
			}
			event.preventDefault()
		},

		onPointerDown(event) {
			// The first pointer of a touch, or any mouse press, starts afresh,
			// so a pointer whose release got lost is not a second finger for ever.
			if (event.isPrimary) {
				this.pointers.clear()
			}
			this.pointers.set(event.pointerId, { clientX: event.clientX, clientY: event.clientY })

			// A second finger is not drawing: it is the start of a gesture.
			if (this.pointers.size > 1) {
				this.draw = null
				this.capture(event)
				this.startGesture()
				return
			}

			if (event.pointerType === 'mouse' && event.button === 1) {
				event.preventDefault()
				this.capture(event)
				this.pan = { pointerId: event.pointerId, start: { x: event.clientX, y: event.clientY }, tx: this.tx, ty: this.ty }
				return
			}

			// A pointer on a face picks that face, and draws nothing. It is not
			// captured either, or its click would not reach the face.
			if (event.button !== 0 || !this.drawingEnabled || event.target.closest?.('.face-box.existing')) {
				return
			}

			const point = this.photoPoint(event)
			if (point) {
				this.capture(event)
				this.draw = { pointerId: event.pointerId, start: point, current: null }
			}
		},

		onPointerMove(event) {
			if (this.pointers.has(event.pointerId)) {
				this.pointers.set(event.pointerId, { clientX: event.clientX, clientY: event.clientY })
			}

			if (this.gesture) {
				this.moveGesture()
			} else if (this.pan?.pointerId === event.pointerId) {
				this.moveTo(this.pan.tx + event.clientX - this.pan.start.x, this.pan.ty + event.clientY - this.pan.start.y)
			} else if (this.draw?.pointerId === event.pointerId) {
				const point = this.photoPoint(event)
				if (point) {
					this.draw = { ...this.draw, current: rectFromPoints(this.draw.start, point) }
				}
			}
		},

		/**
		 * A pointer was let go, or taken away by the browser: only one that
		 * was let go leaves a rectangle.
		 *
		 * @param {PointerEvent} event the pointer
		 */
		onPointerUp(event) {
			this.pointers.delete(event.pointerId)
			if (this.pointers.size < 2) {
				this.gesture = null
			}
			try {
				this.$refs.viewport.releasePointerCapture(event.pointerId)
			} catch {
				// Not captured.
			}

			if (this.pan?.pointerId === event.pointerId) {
				this.pan = null
			}

			if (this.draw?.pointerId === event.pointerId) {
				const drawn = this.draw.current
				this.draw = null
				// A click is not a rectangle, and must not lose the one there was.
				if (event.type === 'pointerup' && drawn && drawn.w >= MIN_DRAWN && drawn.h >= MIN_DRAWN) {
					this.$emit('update:rect', drawn)
				}
			}
		},

		/**
		 * Keeps a drag alive when the pointer leaves the photo.
		 *
		 * @param {PointerEvent} event the pointer
		 */
		capture(event) {
			try {
				this.$refs.viewport.setPointerCapture(event.pointerId)
			} catch {
				// Without it the drag ends at the edge of the photo.
			}
		},

		/** The middle of the two fingers, and how far apart they are. */
		fingers() {
			const [a, b] = [...this.pointers.values()]
			return {
				center: this.viewportPoint({ clientX: (a.clientX + b.clientX) / 2, clientY: (a.clientY + b.clientY) / 2 }),
				distance: Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY),
			}
		},

		startGesture() {
			const { center, distance } = this.fingers()
			this.gesture = {
				scale: this.scale,
				distance,
				anchor: { x: (center.x - this.tx) / this.scale, y: (center.y - this.ty) / this.scale },
			}
		},

		/** Two fingers zoom by how far they moved apart, and move the photo with them. */
		moveGesture() {
			const { center, distance } = this.fingers()
			const factor = this.gesture.distance > 0 ? distance / this.gesture.distance : 1
			this.zoomAround(this.gesture.scale * factor, center, this.gesture.anchor)
		},
	},
}
</script>

<style scoped>
/* As large as the room the dialog leaves for it, in the shape of the photo. */
.face-marking-stage {
	position: relative;
	width: min(var(--face-stage-max-width, 100%), calc(var(--face-stage-max-height, 55vh) * var(--ratio)));
}

.viewport {
	position: relative;
	aspect-ratio: var(--ratio);
	overflow: hidden;
	border-radius: var(--border-radius, 4px);
	user-select: none;
	touch-action: none;
	background: var(--color-background-dark);
}

.viewport.can-draw {
	cursor: crosshair;
}

.viewport.panning {
	cursor: grabbing;
}

.viewport:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

.content {
	position: relative;
	width: 100%;
	height: 100%;
	transform-origin: 0 0;
}

.photo {
	display: block;
	width: 100%;
	height: 100%;
	pointer-events: none;
}

.region-box {
	position: absolute;
	box-sizing: border-box;
	pointer-events: none;
	border: calc(2 * var(--px)) dashed #3498db;
}

.region-box.region-failed {
	border: calc(2 * var(--px)) dotted #e74c3c;
}

.region-box.region-done {
	border: var(--px) dashed rgba(52, 152, 219, 0.6);
}

/* The region the pointer is on in the list beside the photo, to see which it is. */
.region-box.highlighted {
	border: calc(3 * var(--px)) solid #3498db;
	background: rgba(52, 152, 219, 0.15);
}

.face-box {
	position: absolute;
	box-sizing: border-box;
	pointer-events: none;
}

.face-box.existing {
	pointer-events: auto;
	cursor: pointer;
	border: calc(2 * var(--px)) solid #95a5a6;
	box-shadow: 0 0 0 var(--px) rgba(0, 0, 0, 0.4);
}

/* The colour tells where the face came from… */
.face-box.origin-auto {
	border-color: #2ecc71;
}

.face-box.origin-other {
	border-color: #3498db;
}

.face-box.origin-manual {
	border-color: #f1c40f;
}

/* …and the line whether it takes part in the recognition, so that the two
   can be told apart without seeing colours. */
.face-box.clustering-pending {
	border-style: dashed;
}

.face-box.clustering-excluded {
	border-style: dotted;
	border-width: calc(3 * var(--px));
}

/* An ignored face is only there faintly, whatever it is otherwise. */
.face-box.existing.ignored {
	border: var(--px) dotted rgba(236, 240, 241, 0.8);
	box-shadow: 0 0 0 var(--px) rgba(0, 0, 0, 0.25);
	opacity: 0.55;
}

/* A selected face keeps its colour and its line, in a white frame, and all
   that is not selected steps back: there is no doubt which face is meant. */
.face-box.existing.selected {
	border-width: calc(3 * var(--px));
	box-shadow: 0 0 0 calc(2 * var(--px)) #fff, 0 0 0 calc(3 * var(--px)) rgba(0, 0, 0, 0.6);
}

.content:has(.face-box.selected) .face-box.existing:not(.selected),
.content:has(.face-box.selected) .region-box {
	opacity: 0.55;
}

.face-box.existing.ignored.selected,
.content .face-box.existing:not(.selected):hover {
	opacity: 1;
}

.face-box.existing:focus-visible {
	outline: calc(2 * var(--px)) solid var(--color-primary-element);
	outline-offset: calc(4 * var(--px));
}

.face-box .label {
	position: absolute;
	bottom: -1.4em;
	left: 0;
	font-size: calc(11 * var(--px));
	line-height: 1.2;
	background: rgba(0, 0, 0, 0.65);
	color: #fff;
	padding: var(--px) calc(4 * var(--px));
	border-radius: calc(2 * var(--px));
	white-space: nowrap;
}

.face-box.selected .label {
	bottom: -1.6em;
	background: #fff;
	color: #000;
	font-weight: bold;
}

.face-box.drawing {
	border: calc(2 * var(--px)) dashed #3498db;
	background: rgba(52, 152, 219, 0.15);
}

/* Dark and see-through, like the labels of the faces: readable on any photo. */
.zoom-controls {
	position: absolute;
	right: 8px;
	bottom: 8px;
	display: flex;
	gap: 2px;
	padding: 2px;
	border-radius: var(--border-radius-large, 10px);
	background: rgba(0, 0, 0, 0.65);
}

.zoom-controls button {
	min-width: 30px;
	min-height: 30px;
	padding: 0 8px;
	border: none;
	border-radius: var(--border-radius, 4px);
	background: transparent;
	color: #fff;
	font-weight: bold;
}

.zoom-controls button:hover:not(:disabled),
.zoom-controls button:focus-visible {
	background: rgba(255, 255, 255, 0.25);
}

.zoom-controls button:disabled {
	opacity: 0.4;
}
</style>
