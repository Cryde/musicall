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

export const backline = (key, name, { qty = 1, checked = true } = {}) => ({
  key,
  list: 'backline',
  name,
  qty,
  checked
})
