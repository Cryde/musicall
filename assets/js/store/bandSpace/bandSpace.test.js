import assert from 'node:assert/strict'
import { it } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import { useBandSpaceStore } from './bandSpace.js'

it('asks for a name again when the create dialog is reopened', () => {
  setActivePinia(createPinia())
  const store = useBandSpaceStore()

  store.openCreateModal('ElectricNight')
  assert.equal(store.createModalName, 'ElectricNight')

  store.openCreateModal()
  assert.equal(store.createModalName, '')
})
