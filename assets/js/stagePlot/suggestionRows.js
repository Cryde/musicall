// The rows an element suggests for the patch list, as the families' suggestions list them: an input, a
// monitor, a line of backline. `checked` is whether placing the element adds the row (#1466).
export const input = (
  key,
  name,
  microphone,
  { stand = 'Aucun', phantom = false, stereo = false, checked = true } = {}
) => ({ key, list: 'inputs', name, microphone, stand, phantom, stereo, checked })

export const output = (key, name, type, { stereo = false, checked = true } = {}) => ({
  key,
  list: 'outputs',
  name,
  type,
  stereo,
  checked
})

/**
 * A line of backline. Its name may write in its element's properties, `{diameter}` for a size in
 * inches (#1537); `former` is then the name it had before, so a line made then still follows a change.
 */
export const backline = (key, name, { qty = 1, checked = true, former = null } = {}) => ({
  key,
  list: 'backline',
  name,
  qty,
  checked,
  ...(former ? { former } : {})
})
