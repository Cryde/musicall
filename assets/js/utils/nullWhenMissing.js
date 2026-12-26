/**
 * The request's answer, or null on a 404: the thing not existing is an answer. Any other failure is
 * thrown, since it says nothing about whether it exists.
 *
 * @template T
 * @param {Promise<T>} request
 * @returns {Promise<T | null>}
 */
export async function nullWhenMissing(request) {
  try {
    return await request
  } catch (error) {
    if (error?.response?.status === 404) return null
    throw error
  }
}
