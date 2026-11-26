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
