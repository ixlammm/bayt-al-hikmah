import '@vizel/svelte/styles.css';
import '@svgrid/grid/themes/notion.css';
import './admin-manager.css';
import { mount } from 'svelte';

const menuElement = document.getElementById('menu-manager');

if (menuElement) {
	menuElement.querySelector('.manager-loading')?.remove();

	import('./MenuManager.svelte').then(({ default: MenuManager }) => {
		mount(MenuManager, {
			target: menuElement,
			props: {
				dataUrl: menuElement.dataset.dataUrl ?? '',
				saveUrl: menuElement.dataset.saveUrl ?? ''
			}
		});
	});
}

const heroElement = document.getElementById('hero-manager');

if (heroElement) {
	heroElement.querySelector('.manager-loading')?.remove();

	import('./HeroManager.svelte').then(({ default: HeroManager }) => {
		mount(HeroManager, {
			target: heroElement,
			props: {
				dataUrl: heroElement.dataset.dataUrl ?? '',
				saveUrl: heroElement.dataset.saveUrl ?? '',
				booksUrl: heroElement.dataset.booksUrl ?? ''
			}
		});
	});
}

const topBarElement = document.getElementById('top-bar-manager');

if (topBarElement) {
	topBarElement.querySelector('.manager-loading')?.remove();

	import('./TopBarManager.svelte').then(({ default: TopBarManager }) => {
		mount(TopBarManager, {
			target: topBarElement,
			props: {
				dataUrl: topBarElement.dataset.dataUrl ?? '',
				saveUrl: topBarElement.dataset.saveUrl ?? ''
			}
		});
	});
}

const detailsElement = document.getElementById('book-details-editor');

if (detailsElement) {
	import('./BookDetailsEditor.svelte').then(({ default: BookDetailsEditor }) => {
		mount(BookDetailsEditor, {
			target: detailsElement,
			props: {
				initial: detailsElement.dataset.initial ?? '',
				placeholder: detailsElement.dataset.placeholder ?? '',
				inputId: detailsElement.dataset.inputId ?? 'book-details-input'
			}
		});
	});
}

const indexElement = document.getElementById('book-index-editor');

if (indexElement) {
	import('./BookIndexEditor.svelte').then(({ default: BookIndexEditor }) => {
		mount(BookIndexEditor, {
			target: indexElement,
			props: {
				initial: indexElement.dataset.initial ?? '[]',
				inputId: indexElement.dataset.inputId ?? 'book-index-input'
			}
		});
	});
}

// Vizel's link editor uses <input type="url">, whose native validation rejects
// root-relative paths such as /books. Disable that validation so the editor
// accepts the same links the storefront does.
document.addEventListener(
	'focusin',
	(event) => {
		const target = event.target;

		if (!(target instanceof HTMLInputElement) || !target.closest('.vizel-link-editor')) {
			return;
		}

		target.type = 'text';

		if (target.form) target.form.noValidate = true;
	},
	true
);
