/**
 * Element groups on the stage plot (#1536), handled as one: two members or more, never nested. Not
 * the patch list's row groups (`groupFor()`). These write into the editor's lists in place.
 */

/** The members of element group `groupId`, in plot order. */
export function groupMembers(elements, groupId) {
  return groupId ? elements.filter((element) => element.group === groupId) : []
}

/** Whether group `groupId` has two members or more and every one of them is in the Set `ids`. */
export function isWholeGroup(elements, groupId, ids) {
  const members = groupMembers(elements, groupId)

  return members.length > 1 && members.every((member) => ids.has(member.id))
}

/**
 * Takes away every group left with fewer than two members, and the key of the one member left: a
 * group of one is undone, as « Dégrouper » would.
 */
export function withoutLoneGroups(elements, groups) {
  for (let index = groups.length - 1; index >= 0; index--) {
    const members = groupMembers(elements, groups[index].id)
    if (members.length >= 2) continue

    for (const member of members) delete member.group
    groups.splice(index, 1)
  }
}

/**
 * « Grouper »: the elements of `ids` become one group. The first group among them, in plot order,
 * keeps its id and its label and takes the others' members, so no group ever holds another; with
 * none, a new group of `newGroupId` starts with no label.
 *
 * @returns {string|null} The group's id, or null for fewer than two elements.
 */
export function groupElements(elements, groups, ids, newGroupId) {
  const grouped = elements.filter((element) => ids.includes(element.id))
  if (grouped.length < 2) return null

  const kept = grouped.find((element) => element.group)?.group ?? null
  const groupId = kept ?? newGroupId
  if (!kept) groups.push({ id: groupId, label: '' })

  for (const element of grouped) element.group = groupId
  withoutLoneGroups(elements, groups)

  return groupId
}

/** « Dégrouper »: the group goes, its members stay where they are. */
export function ungroup(elements, groups, groupId) {
  for (const member of groupMembers(elements, groupId)) delete member.group
  const index = groups.findIndex((group) => group.id === groupId)
  if (index !== -1) groups.splice(index, 1)
}

/** « Sortir du groupe »: the element stays on the plot, its group undone if one member is left. */
export function leaveGroup(elements, groups, id) {
  const element = elements.find((candidate) => candidate.id === id)
  if (!element) return

  delete element.group
  withoutLoneGroups(elements, groups)
}

/**
 * The group each copy of « Dupliquer » joins, by source id, and the new groups to list: a group copied
 * whole gets a new one with its label, so the copy is a group too; a member copied alone stays in it.
 */
export function copyGroups(sources, elements, groups, nextGroupId) {
  const copiedIds = new Set(sources.map((source) => source.id))
  const newIdFor = new Map()
  const added = []
  const groupOf = new Map()

  for (const source of sources) {
    if (!source.group) {
      groupOf.set(source.id, null)
      continue
    }
    if (!isWholeGroup(elements, source.group, copiedIds)) {
      groupOf.set(source.id, source.group)
      continue
    }
    if (!newIdFor.has(source.group)) {
      const id = nextGroupId()
      newIdFor.set(source.group, id)
      added.push({ id, label: groups.find((group) => group.id === source.group)?.label ?? '' })
    }
    groupOf.set(source.id, newIdFor.get(source.group))
  }

  return { groupOf, added }
}

/**
 * The groups whose label stands for their members' on the Plan, in 3D and on the PDF: those with one,
 * and members to stand around.
 *
 * @returns {Array<{id: string, label: string, members: object[]}>}
 */
export function labelledGroups(elements, groups) {
  return groups
    .map((group) => ({
      id: group.id,
      label: group.label?.trim() ?? '',
      members: groupMembers(elements, group.id)
    }))
    .filter((group) => group.label !== '' && group.members.length > 0)
}

/** The ids of every element whose own label one of labelledGroups() replaces. */
export function idsLabelledByGroup(labelled) {
  return new Set(labelled.flatMap(({ members }) => members.map(({ id }) => id)))
}
