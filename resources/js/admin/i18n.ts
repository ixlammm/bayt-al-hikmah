const messages = {
	'common.save': 'Save',
	'common.saving': 'Saving…',
	'common.saved': 'Saved',
	'common.discard': 'Discard changes',
	'common.delete': 'Delete',
	'common.moveUp': 'Move up',
	'common.moveDown': 'Move down',
	'common.visible': 'Visible',
	'common.hidden': 'Hidden',
	'common.optional': 'optional',
	'common.unsaved': 'Unsaved changes',
	'common.sessionExpired': 'Your session expired. Reload the page and sign in again.',
	'common.requestFailed': 'The request failed. Try again.',

	'menu.addItem': 'Add item',
	'menu.addGroup': 'Add group',
	'menu.addLink': 'Add link',
	'menu.name': 'Name',
	'menu.type': 'Type',
	'menu.link': 'Link',
	'menu.item': 'Item',
	'menu.group': 'Group',
	'menu.linkKind': 'Link',
	'menu.visible': 'Visibility',
	'menu.empty': 'The menu is empty. Add the first item.',
	'menu.deleteItem': 'Delete “{name}” and everything inside it?',
	'menu.deleteGroup': 'Delete the group “{name}” and its links?',
	'menu.deleteLink': 'Delete the link “{name}”?',
	'menu.newItem': 'New item',
	'menu.untitled': 'Untitled',
	'menu.drag': 'Drag to reorder',
	'menu.newGroup': 'New group',
	'menu.newLink': 'New link',
	'menu.previewTitle': 'Storefront preview',
	'menu.previewHelp': 'The visible items, in this order, at the top of the site.',
	'menu.inspector': 'Promo card',
	'menu.inspectorHelp': 'Shown beside this item’s dropdown. Leave it empty to hide the card.',
	'menu.promoTitle': 'Title',
	'menu.promoText': 'Description',
	'menu.promoCta': 'Button label',
	'menu.promoHref': 'Card link',
	'menu.inspectorEmpty': 'Select an item in the list to edit its promo card.',
	'menu.loadFailed': 'Could not load the menu.',
	'menu.saveFailed': 'Could not save the menu.',
	'menu.nothingVisible': 'No visible items yet.',
	'menu.loading': 'Loading the menu…',
	'menu.labelRequired': 'Every menu item needs a name.',
	'menu.previewEmpty': 'No items yet.',

	'topbar.title': 'Top bar messages',
	'topbar.listHelp': 'Shown in this order, every six seconds.',
	'topbar.previewEmpty': 'Nothing to preview yet.',
	'topbar.add': 'Add message',
	'topbar.preview': 'Storefront preview',
	'topbar.empty': 'No messages yet. Add one to show the bar.',
	'topbar.select': 'Select a message to edit it.',
	'topbar.placeholder': 'Write the message…',
	'topbar.active': 'Shown',
	'topbar.inactive': 'Hidden',
	'topbar.newMessage': 'New message',
	'topbar.delete': 'Delete this message?',
	'topbar.formatHint': 'Bold and links are kept; the top bar shows a single line.',
	'topbar.showOnSite': 'Show this message on the site',
	'topbar.loadFailed': 'Could not load the top bar.',
	'topbar.saveFailed': 'Could not save the top bar.',
	'topbar.emptyMessage': 'Write the message first.',
	'topbar.untitled': 'Untitled message'
} as const;

export type MessageKey = keyof typeof messages;

export function t(key: MessageKey, params: Record<string, string | number> = {}): string {
	let message: string = messages[key];

	for (const [name, value] of Object.entries(params)) {
		message = message.replaceAll(`{${name}}`, String(value));
	}

	return message;
}
