<ul class="review-index-list">
	@foreach ($nodes as $node)
		<li>
			<span>{{ $node['title'] }}</span>
			@if (! empty($node['children']))
				@include('admin.reviews._index-tree', ['nodes' => $node['children']])
			@endif
		</li>
	@endforeach
</ul>
