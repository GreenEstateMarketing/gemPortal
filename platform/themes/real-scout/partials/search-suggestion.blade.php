<ul>
    @foreach($items as $item)
        <li><p><a href="{{ $item->url }}">{{ $item->name }}</a></p>
            <p>{{ $item->city ? $item->city->name . ($item->city->state ? ', ' . $item->city->state->name : '') : (($item->details ?: [])['loc_city'] ?? $item->location) }}</p>
        </li>
    @endforeach
</ul>
