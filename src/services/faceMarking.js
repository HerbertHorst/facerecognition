/**
 * @copyright Copyright (c) 2026 Matias De lellis <mati86dl@gmail.com>
 *
 * @license AGPL-3.0-or-later
 */

/**
 * What the dialog to mark faces says about the faces and regions of a photo,
 * and how it places them on it. Everything here is a function of what the
 * server answered, so that the dialog and the photo cannot disagree.
 */
import { translate as t, translatePlural as n } from '@nextcloud/l10n'

/** The states of a marking whose search can be asked for again. */
const SEARCHABLE_AGAIN = ['failed', 'no_face']

/**
 * A rectangle in fractions of the photo as the style of a box on it.
 *
 * @param {{x: number, y: number, w: number, h: number}} rect the rectangle
 */
export function toCss(rect) {
	return {
		left: `${rect.x * 100}%`,
		top: `${rect.y * 100}%`,
		width: `${rect.w * 100}%`,
		height: `${rect.h * 100}%`,
	}
}

/**
 * The rectangle between two points, in fractions of the photo.
 *
 * @param {{x: number, y: number}} a one corner
 * @param {{x: number, y: number}} b the opposite corner
 */
export function rectFromPoints(a, b) {
	return {
		x: Math.min(a.x, b.x),
		y: Math.min(a.y, b.y),
		w: Math.abs(a.x - b.x),
		h: Math.abs(a.y - b.y),
	}
}

/**
 * A box in pixels of the photo as fractions of it.
 *
 * @param {{x: number, y: number, width: number, height: number}} box the box
 * @param {{width: number, height: number}} image the size of the photo
 */
function fractionsOf(box, image) {
	return {
		x: box.x / image.width,
		y: box.y / image.height,
		w: box.width / image.width,
		h: box.height / image.height,
	}
}

/**
 * Whether the face can be deleted: only what was put there by hand. A face of
 * the analysis would come back with the next analysis of the photo, so it can
 * only be ignored.
 *
 * @param {object} face a face of the photo
 */
export function canDelete(face) {
	return face.origin === 'manual'
}

/**
 * Whether the search of the marking can be asked for again.
 *
 * @param {object} face a face of the photo
 */
export function canSearchAgain(face) {
	return SEARCHABLE_AGAIN.includes(face.manualState)
}

/**
 * @param {object} face a face of the photo
 */
export function nameOf(face) {
	if (face.ignored) {
		return t('facerecognition', 'Ignored face')
	}
	return face.personName || t('facerecognition', 'Unnamed person')
}

/**
 * Where the face came from, in words.
 *
 * @param {object} face a face of the photo
 */
function originText(face) {
	if (face.origin === 'manual') {
		return t('facerecognition', 'Marked by hand.')
	}
	return face.manualState === 'confirmed'
		? t('facerecognition', 'Found by the analysis, after it was marked by hand.')
		: t('facerecognition', 'Found by the analysis.')
}

/**
 * Whether the face takes part in the recognition, and why not, in words.
 *
 * @param {object} face a face of the photo
 * @param {{minFaceSize: number, minConfidence: number}} limits the minimums of the clustering
 * @param {boolean} manualSearch whether marked regions are searched
 */
function participationText(face, limits, manualSearch) {
	if (face.clustering === 'participating') {
		return t('facerecognition', 'Used for the recognition.')
	}
	if (face.clustering === 'pending') {
		return manualSearch
			? t('facerecognition', 'Waiting: the next run of the analysis looks for the face in this marking.')
			: t('facerecognition', 'A marking on this photo only: the administrator has not enabled the search of marked areas.')
	}

	switch (face.excludedReason) {
	case 'ignored':
		return t('facerecognition', 'Ignored: it is not shown among the people, and not used for the recognition.')
	case 'too_small':
		return t('facerecognition', 'Not used for the recognition: too small ({size} px, the minimum is {min} px).', {
			size: Math.min(face.width, face.height),
			min: limits.minFaceSize,
		})
	case 'low_confidence':
		return t('facerecognition', 'Not used for the recognition: the confidence is {value}, and the minimum is {min}. You can still name it.', {
			value: face.confidence.toFixed(2),
			min: limits.minConfidence.toFixed(2),
		})
	case 'no_face':
		return t('facerecognition', 'No face was found in the marked area. The marking stays, but it is not used for the recognition.')
	case 'search_failed':
		return t('facerecognition', 'The search of the marked area could not run. It can be asked for again.')
	case 'detached':
		return t('facerecognition', 'Assigned by hand, so the recognition leaves it alone.')
	default:
		return t('facerecognition', 'Not used for the recognition.')
	}
}

/**
 * What a face is, in sentences: where it came from, whether it takes part in
 * the recognition, and what else is worth knowing.
 *
 * @param {object} face a face of the photo
 * @param {{minFaceSize: number, minConfidence: number}} limits the minimums of the clustering
 * @param {boolean} manualSearch whether marked regions are searched
 * @return {string[]}
 */
export function describe(face, limits, manualSearch) {
	const sentences = [originText(face), participationText(face, limits, manualSearch)]
	if (face.boxAdjusted && face.origin === 'manual') {
		sentences.push(t('facerecognition', 'The box was moved onto the face that was found. If that is not the face you meant, mark it again.'))
	}
	return sentences
}

/**
 * The colour and the line of a face: where it came from, and whether it takes
 * part in the recognition. The box on the photo, the heading of the face
 * selected and the legend are all drawn from these.
 *
 * @param {object} face a face of the photo
 */
export function boxClasses(face) {
	return [`origin-${face.origin}`, `clustering-${face.clustering}`, { ignored: face.ignored }]
}

/**
 * A face as the photo draws it.
 *
 * @param {object} face a face of the photo
 * @param {{width: number, height: number}} image the size of the photo
 * @param {{minFaceSize: number, minConfidence: number}} limits the minimums of the clustering
 * @param {boolean} manualSearch whether marked regions are searched
 * @param {boolean} selected whether the user picked it
 */
export function stageFaceOf(face, image, limits, manualSearch, selected) {
	return {
		id: face.id,
		rect: fractionsOf(face, image),
		classes: [...boxClasses(face), { selected }],
		title: [nameOf(face), ...describe(face, limits, manualSearch)].join(' '),
		// An ignored face is only a faint box, without a label that would
		// clutter the photo. Marked by hand shows without colours too.
		// A name another account gave is a question, until the user says so.
		label: face.ignored ? '' : (face.origin === 'manual' ? '✎ ' : '') + (face.personName || (face.suggestion ? face.suggestion.name + '?' : '?')),
	}
}

/** What tells a face of another account from an own one, among the ids of the photo */
const OTHER_PREFIX = 'other-'

/**
 * @param {number} faceId a face of another account
 */
export function otherKey(faceId) {
	return OTHER_PREFIX + faceId
}

/**
 * @param {number|string} key what the photo says was clicked
 */
export function isOtherKey(key) {
	return typeof key === 'string' && key.startsWith(OTHER_PREFIX)
}

/**
 * A face of another account as the photo draws it.
 *
 * @param {object} face a face among the ones of another account
 * @param {object} other the account: user, userName, canEdit
 * @param {{width: number, height: number}} image the size of the photo
 * @param {boolean} selected whether the user picked it
 */
export function stageOtherFaceOf(face, other, image, selected) {
	const name = face.personName || '?'
	return {
		id: otherKey(face.id),
		rect: fractionsOf(face, image),
		classes: ['origin-other', 'clustering-participating', { selected }],
		title: t('facerecognition', '{name}, in the account of {user}', { name: face.personName || t('facerecognition', 'Unnamed person'), user: other.userName }),
		// Whose it is stands in the title of the dialog, once for all of them.
		label: name,
	}
}

/**
 * What came out of the search of a region, in words.
 *
 * @param {object} region a region of the photo
 * @param {boolean} manualSearch whether marked regions are searched
 */
export function regionText(region, manualSearch) {
	if (region.state === 'pending') {
		return manualSearch
			? t('facerecognition', 'Waiting: this area is searched for faces on the next run of the analysis.')
			: t('facerecognition', 'Waiting: the administrator has not enabled the search of marked areas.')
	}
	if (region.state === 'failed') {
		return t('facerecognition', 'The search of this area failed: {error}', { error: region.error ?? '' })
	}
	if (region.foundCount === 0) {
		return t('facerecognition', 'No new face was found in this area.')
	}

	const found = n('facerecognition', '{count} new face found.', '{count} new faces found.', region.foundCount, { count: region.foundCount })
	const unused = region.tooSmallCount + region.lowConfidenceCount
	if (unused === 0) {
		return found
	}
	return found + ' ' + n('facerecognition',
		'{count} of them is too small or too uncertain for the recognition.',
		'{count} of them are too small or too uncertain for the recognition.',
		unused, { count: unused })
}

/**
 * A region as the photo draws it.
 *
 * @param {object} region a region of the photo
 * @param {{width: number, height: number}} image the size of the photo
 * @param {boolean} manualSearch whether marked regions are searched
 * @param {boolean} highlighted whether the pointer is on it in the list
 */
export function stageRegionOf(region, image, manualSearch, highlighted) {
	return {
		id: region.id,
		rect: fractionsOf(region, image),
		classes: [`region-${region.state}`, { highlighted }],
		title: regionText(region, manualSearch),
	}
}

/**
 * What went wrong with a call to the server, in words.
 *
 * @param {Error} error what the call threw
 * @param {string} fallback what to say about it
 */
export function errorText(error, fallback) {
	if (error?.response?.status === 409) {
		return t('facerecognition', 'The face has changed in the meantime. Please check it and try again.')
	}
	const detail = error?.response?.data?.error
	return detail ? `${fallback} (${detail})` : fallback
}
