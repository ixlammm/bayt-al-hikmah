@extends('admin.advanced.layouts.app')

@section('title', __('admin.ipguard.title'))
@section('heading', __('admin.ipguard.title'))
@section('subheading', __('admin.ipguard.subheading'))

@section('actions')
	<form method="GET" action="{{ route('admin.ipguard.lookup') }}" class="filter-bar">
		<input class="input" type="search" name="ip" value="{{ old('ip') }}" placeholder="{{ __('admin.ipguard.lookup_placeholder') }}" dir="ltr" aria-label="{{ __('admin.ipguard.lookup_placeholder') }}" required style="width: 230px">
		<button type="submit" class="btn btn-primary btn-sm">{{ __('admin.ipguard.lookup_action') }}</button>
	</form>
@endsection

@section('content')
	@php
		$formatBytes = function (int $bytes): string {
			if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2).' GB';
			if ($bytes >= 1048576) return number_format($bytes / 1048576, 1).' MB';
			if ($bytes >= 1024) return number_format($bytes / 1024, 1).' KB';
			return $bytes.' B';
		};
		$utc = fn (?int $ts): string => $ts ? gmdate('Y-m-d H:i', $ts).' UTC' : '—';
		$shortUtc = fn (?int $ts): string => $ts ? gmdate('m-d H:i', $ts) : '—';
		$formatRemaining = function (int $seconds): string {
			if ($seconds <= 0) return __('admin.ipguard.expired');
			$days = intdiv($seconds, 86400);
			$hours = intdiv($seconds % 86400, 3600);
			$minutes = intdiv($seconds % 3600, 60);
			if ($days > 0) return $days.'d '.$hours.'h';
			if ($hours > 0) return $hours.'h '.$minutes.'m';
			return max(1, $minutes).'m';
		};
		$sourceLabel = fn (string $source): string => match ($source) {
			'flashproxy-lite' => __('admin.ipguard.source_flashproxy'),
			'tor' => __('admin.ipguard.source_tor'),
			default => $source,
		};
		$nowSeconds = now()->timestamp;
	@endphp

	@if ($error)
		<div class="alert alert-error" role="alert">{{ $error }}</div>
	@endif

	@if ($stats)
		@php
			$badIps = $stats['badIps'] ?? [];
			$activeBad = (int) ($badIps['active'] ?? 0);
			$totalBad = (int) ($badIps['total'] ?? 0);
			$bySource = $badIps['bySource'] ?? [];
			$breakdown = collect($bySource)
				->map(fn ($count, $source) => __('admin.ipguard.stats.source_breakdown', ['source' => $sourceLabel((string) $source), 'count' => $count]))
				->implode(' · ');
			$torSeen = (int) ($stats['torSeen'] ?? 0);
			$usage = $stats['proxyUsageToday'] ?? ['bytes' => 0, 'requests' => 0];
			$usedBytes = (int) ($usage['bytes'] ?? 0);
			$limitBytes = (int) ($stats['proxyDailyLimit']['limitBytes'] ?? 0);
			$remainingBytes = $stats['proxyDailyLimit']['remainingBytes'] ?? null;
			$usagePercent = $limitBytes > 0 ? min(100, ($usedBytes / $limitBytes) * 100) : 0;
			$asnRows = (int) ($stats['asnRows'] ?? 0);
			$asnImportedAt = $stats['meta']['asnImportedAt'] ?? null;
		@endphp

		<div class="stat-grid">
			<article class="kpi">
				<div class="kpi-head">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>
					</svg>
					<span class="kpi-label">{{ __('admin.ipguard.stats.bad_ips') }}</span>
					<span class="kpi-scope">{{ __('admin.dashboard.live') }}</span>
				</div>
				<div class="kpi-body">
					<div class="kpi-value">{{ number_format($activeBad) }}</div>
					<p class="kpi-note">{{ __('admin.ipguard.stats.bad_ips_note', ['active' => number_format($activeBad), 'total' => number_format($totalBad)]) }}@if ($breakdown !== '') · {{ $breakdown }}@endif</p>
				</div>
				<div class="kpi-visual">
					<div class="meter" role="progressbar" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('admin.ipguard.stats.bad_ips') }}">
						<span class="meter-fill is-success" style="width: 100%"></span>
					</div>
				</div>
				<div class="kpi-foot">
					<a href="{{ route('admin.ipguard.index', ['status' => 'active']) }}">
						{{ __('admin.ipguard.status_active') }}
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
					</a>
				</div>
			</article>

			<article class="kpi">
				<div class="kpi-head">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/>
					</svg>
					<span class="kpi-label">{{ __('admin.ipguard.stats.tor_seen') }}</span>
					<span class="kpi-scope">{{ __('admin.ipguard.source_tor') }}</span>
				</div>
				<div class="kpi-body">
					<div class="kpi-value">{{ number_format($torSeen) }}</div>
					<p class="kpi-note">{{ __('admin.ipguard.stats.tor_seen_note') }}</p>
				</div>
				<div class="kpi-visual">
					<div class="meter" role="progressbar" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('admin.ipguard.stats.tor_seen') }}">
						<span class="meter-fill is-success" style="width: 100%"></span>
					</div>
				</div>
				<div class="kpi-foot">
					<a href="{{ route('admin.ipguard.index', ['source' => 'tor']) }}">
						{{ __('admin.ipguard.source_tor') }}
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
					</a>
				</div>
			</article>

			<article class="kpi">
				<div class="kpi-head">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M12 2v20"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
					</svg>
					<span class="kpi-label">{{ __('admin.ipguard.stats.proxy_usage') }}</span>
					<span class="kpi-scope">{{ $usage['day'] ?? now()->format('Y-m-d') }}</span>
				</div>
				<div class="kpi-body">
					<div class="kpi-value">{{ $formatBytes($usedBytes) }}</div>
					<p class="kpi-note">
						@if ($limitBytes > 0)
							{{ __('admin.ipguard.stats.proxy_usage_note', ['used' => $formatBytes($usedBytes), 'limit' => $formatBytes($limitBytes)]) }}
							@if ($remainingBytes !== null)
								· {{ __('admin.ipguard.stats.proxy_remaining', ['remaining' => $formatBytes((int) $remainingBytes)]) }}
							@endif
						@else
							{{ __('admin.ipguard.stats.proxy_usage_unlimited', ['used' => $formatBytes($usedBytes)]) }}
						@endif
					</p>
				</div>
				<div class="kpi-visual">
					<div class="meter" role="progressbar" aria-valuenow="{{ round($usagePercent) }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('admin.ipguard.stats.proxy_usage') }}">
						<span class="meter-fill {{ $usagePercent >= 90 ? 'is-danger' : 'is-success' }}" style="width: {{ $usagePercent }}%"></span>
					</div>
				</div>
				<div class="kpi-foot">
					<span>{{ __('admin.ipguard.requests', ['count' => number_format((int) ($usage['requests'] ?? 0))]) }}</span>
				</div>
			</article>

			<article class="kpi">
				<div class="kpi-head">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/>
					</svg>
					<span class="kpi-label">{{ __('admin.ipguard.stats.asn_db') }}</span>
					<span class="kpi-scope">iplocate.io</span>
				</div>
				<div class="kpi-body">
					<div class="kpi-value">{{ number_format($asnRows) }}</div>
					<p class="kpi-note">{{ __('admin.ipguard.stats.asn_db_note', ['count' => number_format($asnRows)]) }} · {{ $asnImportedAt ? __('admin.ipguard.stats.asn_db_updated', ['time' => $utc((int) $asnImportedAt)]) : __('admin.ipguard.stats.asn_db_missing') }}</p>
				</div>
				<div class="kpi-visual">
					<div class="meter" role="progressbar" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('admin.ipguard.stats.asn_db') }}">
						<span class="meter-fill is-success" style="width: 100%"></span>
					</div>
				</div>
				<div class="kpi-foot">
					<span class="cell-sub">{{ $stats['meta']['asnFile'] ?? '—' }}</span>
				</div>
			</article>
		</div>
	@endif

	@if ($list)
		@php
			$items = $list['items'] ?? [];
			$total = (int) ($list['total'] ?? 0);
			$page = (int) ($list['page'] ?? 1);
			$pages = (int) ($list['pages'] ?? 1);
			$perPage = (int) ($list['per_page'] ?? 25);
			$from = $total === 0 ? 0 : ($page - 1) * $perPage + 1;
			$to = min($total, $page * $perPage);
			$hasFilters = $filters['q'] !== '' || $filters['source'] !== '' || $filters['status'] !== 'all';
		@endphp

		<section class="panel">
			<div class="panel-head has-border">
				<div>
					<h2 class="panel-title">{{ __('admin.ipguard.title') }}</h2>
					<p class="panel-desc">{{ __('admin.ipguard.subheading') }}</p>
				</div>
				<div class="panel-actions">
					<span class="chip"><span class="dot dot-success" aria-hidden="true"></span> {{ number_format($total) }}</span>
				</div>
			</div>

			<div class="panel-body pt">
				<form method="GET" action="{{ route('admin.ipguard.index') }}" class="filter-bar">
					<input class="input" type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('admin.ipguard.search_placeholder') }}" dir="ltr" aria-label="{{ __('admin.ipguard.search_placeholder') }}">
					<select class="input" name="source" aria-label="{{ __('admin.ipguard.table.reputation') }}">
						<option value="">{{ __('admin.ipguard.all_sources') }}</option>
						@foreach ($sources as $source)
							<option value="{{ $source }}" @selected($filters['source'] === $source)>{{ $sourceLabel((string) $source) }}</option>
						@endforeach
					</select>
					<select class="input" name="status" aria-label="{{ __('admin.ipguard.table.status') }}">
						<option value="all" @selected($filters['status'] === 'all')>{{ __('admin.ipguard.all_statuses') }}</option>
						<option value="active" @selected($filters['status'] === 'active')>{{ __('admin.ipguard.status_active') }}</option>
						<option value="expired" @selected($filters['status'] === 'expired')>{{ __('admin.ipguard.status_expired') }}</option>
					</select>
					<select class="input" name="sort" aria-label="{{ __('admin.ipguard.table.timeline') }}">
						<option value="last_seen" @selected($filters['sort'] === 'last_seen')>{{ __('admin.ipguard.sort_last_seen') }}</option>
						<option value="first_seen" @selected($filters['sort'] === 'first_seen')>{{ __('admin.ipguard.sort_first_seen') }}</option>
						<option value="expires_at" @selected($filters['sort'] === 'expires_at')>{{ __('admin.ipguard.sort_expires_at') }}</option>
						<option value="ip" @selected($filters['sort'] === 'ip')>{{ __('admin.ipguard.sort_ip') }}</option>
					</select>
					<select class="input" name="dir" aria-label="direction">
						<option value="desc" @selected($filters['dir'] === 'desc')>{{ __('admin.ipguard.sort_dir_desc') }}</option>
						<option value="asc" @selected($filters['dir'] === 'asc')>{{ __('admin.ipguard.sort_dir_asc') }}</option>
					</select>
					<button type="submit" class="btn btn-secondary btn-sm">{{ __('admin.ipguard.apply') }}</button>
					@if ($hasFilters)
						<a class="btn btn-ghost btn-sm" href="{{ route('admin.ipguard.index') }}">{{ __('admin.ipguard.reset') }}</a>
					@endif
				</form>
			</div>

			<div class="panel-body flush">
				<div class="table-wrap">
					<table class="data-table">
						<thead>
							<tr>
								<th>{{ __('admin.ipguard.table.ip') }}</th>
								<th>{{ __('admin.ipguard.table.asn') }}</th>
								<th>{{ __('admin.ipguard.table.reputation') }}</th>
								<th>{{ __('admin.ipguard.table.status') }}</th>
								<th>{{ __('admin.ipguard.table.timeline') }}</th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							@forelse ($items as $item)
								<tr>
									<td>
										<div class="cell-main">
											<a class="ip-link" href="{{ route('admin.ipguard.show', ['ip' => $item['ip']]) }}">{{ $item['ip'] }}</a>
										</div>
										<div class="cell-sub">
											{{ trans_choice('admin.ipguard.record_count', count($item['records']), ['count' => count($item['records'])]) }}
											@if ($item['torSeen'])
												· <span class="badge badge-danger badge-no-dot">{{ __('admin.ipguard.tor_seen_flag') }}</span>
											@endif
										</div>
									</td>
									<td>
										@if (! empty($item['asn']))
											<div class="cell-main">{{ $item['asn']['org'] ?? $item['asn']['name'] ?? 'AS'.$item['asn']['asn'] }}</div>
											<div class="cell-sub">
												<span class="mono">AS{{ $item['asn']['asn'] }}</span>
												@if (! empty($item['asn']['name'])) · {{ $item['asn']['name'] }} @endif
												@if (! empty($item['asn']['domain'])) · {{ $item['asn']['domain'] }} @endif
											</div>
										@else
											<span class="cell-sub">{{ __('admin.ipguard.no_asn') }}</span>
										@endif
									</td>
									<td>
										<div class="reason-list">
											@foreach ($item['records'] as $record)
												<span class="badge {{ $record['active'] ? ($record['source'] === 'tor' ? 'badge-danger' : 'badge-warning') : 'badge-muted' }} badge-no-dot" title="{{ $utc($record['expiresAt']) }}">
													{{ $sourceLabel($record['source']) }}@unless ($record['active']) · {{ __('admin.ipguard.expired_label') }}@endunless
												</span>
											@endforeach
										</div>
									</td>
									<td>
										<span class="badge {{ $item['active'] ? 'badge-success' : 'badge-muted' }}">
											{{ $item['active'] ? __('admin.ipguard.status_active') : __('admin.ipguard.status_expired') }}
										</span>
									</td>
									<td>
										<div class="sub-list">
											<span class="cell-sub" title="{{ $utc($item['firstSeen']) }}">{{ __('admin.ipguard.first_seen') }} {{ $shortUtc($item['firstSeen']) }}</span>
											<span class="cell-sub" title="{{ $utc($item['lastSeen']) }}">{{ __('admin.ipguard.last_seen') }} {{ $shortUtc($item['lastSeen']) }}</span>
											<span class="cell-sub" title="{{ $utc($item['expiresAt']) }}">{{ __('admin.ipguard.expires') }} {{ $shortUtc($item['expiresAt']) }} · {{ $formatRemaining($item['expiresAt'] - $nowSeconds) }}</span>
										</div>
									</td>
									<td>
										<div class="row-actions">
											<a class="btn btn-secondary btn-sm" href="{{ route('admin.ipguard.show', ['ip' => $item['ip']]) }}">{{ __('admin.ipguard.inspect') }}</a>
										</div>
									</td>
								</tr>
							@empty
								<tr class="is-empty">
									<td colspan="6">
										<div class="cell-main">{{ $hasFilters ? __('admin.ipguard.no_matches') : __('admin.ipguard.no_bad_ips') }}</div>
										<div class="cell-sub">{{ __('admin.ipguard.empty_help') }}</div>
									</td>
								</tr>
							@endforelse
						</tbody>
					</table>
				</div>
			</div>

			<div class="panel-foot">
				<span>{{ __('admin.ipguard.shown', ['from' => $from, 'to' => $to, 'total' => number_format($total)]) }}</span>
				@if ($pages > 1)
					<span>
						@if ($page <= 1)
							<span class="btn btn-ghost btn-sm" aria-disabled="true">{{ __('admin.list_previous') }}</span>
						@else
							<a class="btn btn-ghost btn-sm" href="{{ route('admin.ipguard.index', array_merge($filters, ['page' => $page - 1])) }}">{{ __('admin.list_previous') }}</a>
						@endif
						<span class="cell-sub">{{ $page }} / {{ $pages }}</span>
						@if ($page >= $pages)
							<span class="btn btn-ghost btn-sm" aria-disabled="true">{{ __('admin.list_next') }}</span>
						@else
							<a class="btn btn-ghost btn-sm" href="{{ route('admin.ipguard.index', array_merge($filters, ['page' => $page + 1])) }}">{{ __('admin.list_next') }}</a>
						@endif
					</span>
				@endif
			</div>
		</section>
	@endif
@endsection
