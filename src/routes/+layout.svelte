<script lang="ts">
	import '../app.css';
	import TopHat from '#lib/components/TopHat.svelte';
	import Header from '#lib/components/Header.svelte';

	let { children } = $props();
</script>

<TopHat />
<Header />

{@render children()}
