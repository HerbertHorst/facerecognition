/**
 * @copyright Copyright (c) 2026 Matias De lellis <mati86dl@gmail.com>
 *
 * @license AGPL-3.0-or-later
 */

/**
 * The faces of a single photo: what is on it, and what the user puts there by
 * hand. See ApiController for what each call does.
 */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const api = (path) => generateUrl('/apps/facerecognition/api/2.0' + path)

/**
 * The faces of a file with their state, the regions queued on it, the minimums
 * of the clustering, whether marked regions are searched, and the size of the
 * photo in the pixels all of that is measured in.
 *
 * @param {number} fileId the file
 * @return {Promise<object>} faces, regions, limits, manualSearch, image,
 *  analyzed, others
 */
export async function getFacesOfFile(fileId) {
	return (await axios.get(api(`/file/${fileId}/faces`), { params: { withImage: 1, withOthers: 1 } })).data
}

/**
 * Says who a face of another account is, in that account, or with no name
 * that it is not who it was. That account has to allow it.
 *
 * @param {number} faceId a face of another account
 * @param {string} name the name of the person, or '' to take the name away
 */
export async function nameFaceOfOther(faceId, name) {
	return (await axios.put(api(`/shared/face/${faceId}/name`), { name })).data
}

/**
 * Adds a face the user drew. The rectangle is in fractions of the photo, and
 * goes with the size of the photo it was drawn on.
 *
 * @param {object} marking fileId, personName, x, y, width, height, imageWidth, imageHeight
 */
export async function addManualFace(marking) {
	return (await axios.post(api('/face/manual'), marking)).data
}

/**
 * Queues a region of the photo to be searched for faces again.
 *
 * @param {object} region fileId, x, y, width, height, imageWidth, imageHeight
 */
export async function addManualRegion(region) {
	return (await axios.post(api('/face/region'), region)).data
}

/**
 * Names a face that is in no group yet.
 *
 * @param {number} faceId the face
 * @param {string} name the name of the person
 */
export async function nameFace(faceId, name) {
	return (await axios.put(api(`/face/${faceId}/name`), { name })).data
}

/**
 * Says who a group is. With a face, only that face goes to the person, and
 * the others of the group stay as they are.
 *
 * @param {number} clusterId the group
 * @param {string} name the name of the person
 * @param {number} [faceId] the only face to move
 */
export async function assignCluster(clusterId, name, faceId) {
	const params = faceId === undefined ? { name } : { name, face_id: faceId }
	return (await axios.put(generateUrl(`/apps/facerecognition/cluster/${clusterId}`), params)).data
}

/**
 * @param {number[]} faceIds faces put there by hand
 */
export async function deleteFaces(faceIds) {
	return (await axios.post(api('/faces/delete'), { faceIds })).data
}

/**
 * @param {number[]} faceIds the faces
 */
export async function ignoreFaces(faceIds) {
	return (await axios.post(api('/faces/ignore'), { faceIds })).data
}

/**
 * @param {number[]} faceIds the faces
 */
export async function unignoreFaces(faceIds) {
	return (await axios.post(api('/faces/unignore'), { faceIds })).data
}

/**
 * Asks for the search of markings again, after it failed or found no face.
 *
 * @param {number[]} faceIds the markings
 */
export async function searchFacesAgain(faceIds) {
	return (await axios.post(api('/faces/search'), { faceIds })).data
}

/**
 * @param {number[]} regionIds regions drawn to be searched
 */
export async function deleteRegions(regionIds) {
	return (await axios.post(api('/regions/delete'), { regionIds })).data
}
