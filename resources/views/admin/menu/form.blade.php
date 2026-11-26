@extends('admin.layouts.app')

@section('title', $title)
@section('eyebrow', __('admin.menu.eyebrow'))
@section('heading', $title)

@php
	$groupRows = old('groups', $groups->map(fn ($group) => [
		'title' => $group->title,
		'links' => $group->links->map(fn ($link) => ['label' => $link->label, 'href' => $link->href])->all(),
	])->all());

	if (! is_array($groupRows) || $groupRows === []) {
		$groupRows = [['title' => null, 'links' => [['label' => '', 'href' => '']]]];
	}

	$groupPhrase = trans_choice('admin.menu.groups_count', count($groupRows));
@endphp

@section('content')
	<form method="POST" action="{{ $action }}">
		@csrf
		@if ($method !== 'POST')
			@method($method)
		@endif

		<section class="card">
			<div class="card-head">
				<div>
					<h2>{{ __('admin.menu.details_title') }}</h2>
					<p class="muted">{{ __('admin.menu.details_help') }}</p>
				</div>
			</div>
			<div class="card-body">
				<div class="form-stack">
					<div class="field-grid">
						<label class="field">
							<span class="field-label">{{ __('admin.menu.label') }}</span>
							<input class="input" type="text" name="label" value="{{ old('label', $item->label) }}" maxlength="100" dir="auto" placeholder="{{ __('admin.menu.label_placeholder') }}" required autofocus>
						</label>
						<label class="field">
							<span class="field-label">{{ __('admin.menu.href') }} <span class="muted">({{ __('admin.common.optional') }})</span></span>
							<input class="input" type="text" name="href" value="{{ old('href', $item->href) }}" maxlength="255" dir="ltr" placeholder="{{ __('admin.menu.href_placeholder') }}">
							<span class="field-hint">{{ __('admin.menu.href_help') }}</span>
						</label>
					</div>

					<div class="checkbox-row">
						<input type="hidden" name="is_visible" value="0">
						<label class="checkbox">
							<input type="checkbox" name="is_visible" value="1" @checked((bool) old('is_visible', $item->is_visible))>
							{{ __('admin.menu.show') }}
						</label>
					</div>
				</div>
			</div>
		</section>

		<section class="card">
			<div class="card-head">
				<div>
					<h2>{{ __('admin.menu.groups_title') }}</h2>
					<p class="muted">{{ __('admin.menu.groups_help') }}</p>
				</div>
				<button type="button" class="btn btn-secondary btn-sm" id="add-group">+ {{ __('admin.menu.add_group') }}</button>
			</div>
			<div class="card-body">
				<p class="section-note">
					{{ __('admin.menu.groups_note', ['count' => $groupPhrase]) }}
				</p>

				<div class="groups" id="groups">
					@foreach ($groupRows as $groupIndex => $group)
						@php
							$links = is_array($group['links'] ?? null) ? $group['links'] : [];
							$links = $links === [] ? [['label' => '', 'href' => '']] : $links;
						@endphp
						<div class="group-card" data-group data-group-index="{{ $groupIndex }}" data-link-count="{{ count($links) }}">
							<div class="group-card-head">
								<label class="field">
									<span class="field-label">{{ __('admin.menu.group_title') }} <span class="muted">({{ __('admin.common.optional') }})</span></span>
									<input class="input" type="text" name="groups[{{ $groupIndex }}][title]" value="{{ $group['title'] ?? '' }}" maxlength="100" dir="auto" placeholder="{{ __('admin.menu.group_placeholder') }}">
								</label>
								<button type="button" class="btn btn-ghost btn-sm danger-text" data-remove-group>{{ __('admin.menu.remove_group') }}</button>
							</div>

							<div class="links" data-links>
								@foreach ($links as $linkIndex => $link)
									<div class="link-row" data-link>
										<input class="input" type="text" name="groups[{{ $groupIndex }}][links][{{ $linkIndex }}][label]" value="{{ $link['label'] ?? '' }}" maxlength="100" dir="auto" placeholder="{{ __('admin.menu.link_label_placeholder') }}">
										<input class="input" type="text" dir="ltr" name="groups[{{ $groupIndex }}][links][{{ $linkIndex }}][href]" value="{{ $link['href'] ?? '' }}" maxlength="255" placeholder="{{ __('admin.menu.href_placeholder') }}">
										<button type="button" class="btn btn-icon danger-text" data-remove-link aria-label="{{ __('admin.common.remove_link') }}">×</button>
									</div>
								@endforeach
							</div>

							<div class="group-footer">
								<button type="button" class="btn btn-secondary btn-sm" data-add-link>+ {{ __('admin.menu.add_link') }}</button>
								<span class="muted">{{ __('admin.menu.empty_links_note') }}</span>
							</div>
						</div>
					@endforeach
				</div>
			</div>
		</section>

		<section class="card">
			<div class="card-head">
				<div>
					<h2>{{ __('admin.menu.promo_title') }} <span class="muted">({{ __('admin.common.optional') }})</span></h2>
					<p class="muted">{{ __('admin.menu.promo_help') }}</p>
				</div>
			</div>
			<div class="card-body">
				<div class="form-stack">
					<div class="field-grid">
						<label class="field">
							<span class="field-label">{{ __('admin.menu.promo_heading') }}</span>
							<input class="input" type="text" name="promo_title" value="{{ old('promo_title', $item->promo_title) }}" maxlength="150" dir="auto" placeholder="{{ __('admin.menu.promo_heading_placeholder') }}">
						</label>
						<label class="field">
							<span class="field-label">{{ __('admin.menu.promo_text') }}</span>
							<input class="input" type="text" name="promo_text" value="{{ old('promo_text', $item->promo_text) }}" maxlength="255" dir="auto" placeholder="{{ __('admin.menu.promo_text_placeholder') }}">
						</label>
						<label class="field">
							<span class="field-label">{{ __('admin.menu.promo_cta') }}</span>
							<input class="input" type="text" name="promo_cta" value="{{ old('promo_cta', $item->promo_cta) }}" maxlength="100" dir="auto" placeholder="{{ __('admin.menu.promo_cta_placeholder') }}">
						</label>
						<label class="field">
							<span class="field-label">{{ __('admin.menu.promo_href') }}</span>
							<input class="input" type="text" name="promo_href" value="{{ old('promo_href', $item->promo_href) }}" maxlength="255" dir="ltr" placeholder="{{ __('admin.menu.href_placeholder') }}">
						</label>
					</div>
					<p class="field-hint">{{ __('admin.menu.promo_note') }}</p>
				</div>
			</div>
		</section>

		<div class="form-actions">
			<button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
			<a class="btn btn-ghost" href="{{ route('admin.menu.index') }}">{{ __('admin.common.cancel') }}</a>
		</div>
	</form>
@endsection

@push('scripts')
	<script>
		(() => {
			const groups = document.getElementById('groups');
			const addGroupButton = document.getElementById('add-group');
			if (!groups || !addGroupButton) return;

			const text = {
				groupTitle: @js(__('admin.menu.group_title')),
				groupOptional: @js('('.__('admin.common.optional').')'),
				groupPlaceholder: @js(__('admin.menu.group_placeholder')),
				removeGroup: @js(__('admin.menu.remove_group')),
				linkLabel: @js(__('admin.menu.link_label_placeholder')),
				linkHref: @js(__('admin.menu.href_placeholder')),
				removeLink: @js(__('admin.common.remove_link')),
				addLink: @js(__('admin.menu.add_link')),
				emptyLinks: @js(__('admin.menu.empty_links_note')),
			};

			let groupCounter = {{ count($groupRows) }};

			const linkRow = (groupIndex, linkIndex) => `
				<div class="link-row" data-link>
					<input class="input" type="text" name="groups[${groupIndex}][links][${linkIndex}][label]" maxlength="100" dir="auto" placeholder="${text.linkLabel}">
					<input class="input" type="text" dir="ltr" name="groups[${groupIndex}][links][${linkIndex}][href]" maxlength="255" placeholder="${text.linkHref}">
					<button type="button" class="btn btn-icon danger-text" data-remove-link aria-label="${text.removeLink}">×</button>
				</div>`;

			const groupCard = (groupIndex) => `
				<div class="group-card" data-group data-group-index="${groupIndex}" data-link-count="0">
					<div class="group-card-head">
						<label class="field">
							<span class="field-label">${text.groupTitle} <span class="muted">${text.groupOptional}</span></span>
							<input class="input" type="text" name="groups[${groupIndex}][title]" maxlength="100" dir="auto" placeholder="${text.groupPlaceholder}">
						</label>
						<button type="button" class="btn btn-ghost btn-sm danger-text" data-remove-group>${text.removeGroup}</button>
					</div>
					<div class="links" data-links></div>
					<div class="group-footer">
						<button type="button" class="btn btn-secondary btn-sm" data-add-link>+ ${text.addLink}</button>
						<span class="muted">${text.emptyLinks}</span>
					</div>
				</div>`;

			const bindLink = (row) => {
				row.querySelector('[data-remove-link]')?.addEventListener('click', () => row.remove());
			};

			const bindGroup = (card) => {
				const links = card.querySelector('[data-links]');
				const groupIndex = card.dataset.groupIndex;
				let linkCounter = Number(card.dataset.linkCount || 0);

				const addLink = () => {
					links.insertAdjacentHTML('beforeend', linkRow(groupIndex, 'l' + linkCounter++));
					bindLink(links.lastElementChild);
				};

				card.querySelector('[data-add-link]')?.addEventListener('click', addLink);
				card.querySelector('[data-remove-group]')?.addEventListener('click', () => card.remove());
				links.querySelectorAll('[data-link]').forEach(bindLink);

				if (!links.querySelector('[data-link]')) addLink();
			};

			groups.querySelectorAll('[data-group]').forEach(bindGroup);

			addGroupButton.addEventListener('click', () => {
				const groupIndex = 'g' + groupCounter++;
				groups.insertAdjacentHTML('beforeend', groupCard(groupIndex));
				bindGroup(groups.lastElementChild);
			});
		})();
	</script>
@endpush
