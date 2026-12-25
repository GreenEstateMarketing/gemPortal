{{--
    Printable / save-as-PDF sheet for a listing - PublicController::getPropertyPrint()
    (/properties/{slug}/print). Standalone document: no theme header, footer or
    assets. Opens the print dialog once images (and the QR code) have loaded;
    ?noprint=1 skips that (handy for checking the layout).
--}}
@php
    use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;

    $spacedPrice = fn ($price, $currency) => preg_replace('/^([^\d]+)(?=\d)/u', '$1 ', format_price($price, $currency));

    $imageList = array_values($property->images ?: []);
    $thumbs = array_slice($imageList, 1, 3);
    $isHome = PropertySchema::isHomeCategory($property->category);

    // Same badge rules as the property page.
    $closedBadges = ['sold' => __('Sold'), 'rented' => __('Rented'), 'closed' => __('Closed')];
    $statusValue = $property->status->getValue();
    $isRent = $property->type->getValue() === 'rent';
    $badgeModifier = isset($closedBadges[$statusValue]) ? 'closed' : ($isRent ? 'rent' : 'sale');
    $badgeText = $closedBadges[$statusValue] ?? ($isRent ? __('For Rent') : __('For Sale'));

    $detailItems = collect($detailSections)->flatMap(fn ($section) => $section['items'])->keyBy('key');
    $buildingType = null;
    foreach (['building_type', 'house_type', 'flat_type', 'office_type', 'shop_type', 'factory_type', 'industrial_property_type', 'plot_type', 'agri_land_type'] as $typeKey) {
        if ($detailItems->has($typeKey)) {
            $buildingType = $detailItems[$typeKey]['value'];
            break;
        }
    }
    $listedAt = $property->date_published ?: $property->created_at;
    $daysListed = $listedAt ? (int) $listedAt->diffInDays(now()) : null;
    $summaryItems = array_filter([
        __('Property Type') => $property->category ? __($property->category->name) : null,
        __('Building Type') => $buildingType,
        __('Storeys') => $property->number_floor ? number_format($property->number_floor) : null,
        __('Area') => $property->square ? $property->square_text : null,
        __('Title') => $detailItems['ownership_status']['value'] ?? null,
        __('Built In') => $property->built_in ?: null,
        __('Time on GREEN PROPERTIES') => $daysListed !== null
            ? ($daysListed === 0 ? __('Listed today') : trans_choice(':count day|:count days', $daysListed, ['count' => $daysListed]))
            : null,
    ]);

    $author = $property->author;
    $hasAgent = $author && $author->id;
    $agentPhotoUrl = $hasAgent ? ($author->image_path ? Storage::url($author->image_path) : $author->avatar_url) : null;
    $address = trim($property->location . ($property->city ? ', ' . $property->city->name : ''), ', ');
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ current_site_direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $property->name }} — {{ __('Print') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --green: #3c9a3f;
            --green-dark: #2f7d32;
            --green-soft: #eaf5ea;
            --text: #1f2933;
            --muted: #6b7280;
            --border: #e3e6e8;
        }

        * { box-sizing: border-box; }

        html, body {
            margin: 0;
            background: #eef1f4;
            color: var(--text);
            font-family: 'Source Sans Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            font-size: 12px;
            line-height: 1.5;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        @page { size: A4; margin: 14mm; }

        .toolbar {
            position: sticky;
            top: 0;
            z-index: 2;
            display: flex;
            justify-content: center;
            gap: 10px;
            padding: 12px 16px;
            background: #fff;
            border-bottom: 1px solid var(--border);
        }

        .toolbar button {
            font: inherit;
            font-size: 13px;
            font-weight: 600;
            padding: 8px 20px;
            border-radius: 999px;
            border: 1px solid var(--border);
            background: #fff;
            color: var(--text);
            cursor: pointer;
        }

        .toolbar button.primary {
            background: var(--green);
            border-color: var(--green);
            color: #fff;
        }

        .sheet {
            width: 210mm;
            max-width: 100%;
            margin: 20px auto;
            padding: 14mm;
            background: #fff;
            box-shadow: 0 6px 24px rgba(17, 24, 39, 0.12);
        }

        .head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            padding-bottom: 12px;
            border-bottom: 3px solid var(--green);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 18px;
            font-weight: 700;
            letter-spacing: 0.01em;
        }

        .brand img { height: 34px; width: auto; }
        .brand .accent { color: var(--green); }

        .head-meta { text-align: right; color: var(--muted); font-size: 11px; }
        .head-meta strong { display: block; color: var(--text); font-size: 12px; }

        .title-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            margin: 16px 0 12px;
        }

        h1 { margin: 0 0 4px; font-size: 22px; line-height: 1.25; }
        .address { margin: 0; color: var(--muted); font-size: 12.5px; }

        .price-block { text-align: right; flex: none; }
        .price { font-size: 24px; font-weight: 700; color: var(--green-dark); white-space: nowrap; }

        .badge {
            display: inline-block;
            margin-top: 4px;
            padding: 2px 9px;
            border-radius: 4px;
            color: #fff;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            background: var(--green);
        }

        .badge--rent { background: #1a1a1a; }
        .badge--closed { background: #6b7280; }

        .photos { display: grid; grid-template-columns: 2fr 1fr; gap: 6px; break-inside: avoid; }
        .photos--single { grid-template-columns: 1fr; }
        .photos img { width: 100%; height: 100%; object-fit: cover; border-radius: 6px; display: block; background: #eef0f2; }
        .photo-main { height: 78mm; min-height: 0; }
        /* minmax(0, 1fr): rows share the fixed height instead of growing to
           each photo's natural height. */
        .photo-thumbs { display: grid; grid-auto-rows: minmax(0, 1fr); gap: 6px; height: 78mm; min-height: 0; overflow: hidden; }
        .photo-thumbs img { min-height: 0; }

        .stats {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 14px 0 4px;
            break-inside: avoid;
        }

        .stat {
            flex: 1 1 0;
            min-width: 90px;
            padding: 8px 10px;
            border: 1px solid var(--border);
            border-radius: 8px;
            text-align: center;
        }

        .stat b { display: block; font-size: 15px; }
        .stat span { color: var(--muted); font-size: 10.5px; }

        section { margin-top: 16px; break-inside: avoid; }

        h2 {
            margin: 0 0 8px;
            padding-bottom: 4px;
            font-size: 14px;
            border-bottom: 1px solid var(--border);
        }

        h3 { margin: 10px 0 6px; font-size: 12px; color: var(--green-dark); }

        .description { color: #374151; }
        .description p { margin: 0 0 6px; }
        .description img, .description iframe { display: none; }

        .grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 6px 14px;
        }

        .grid div b { display: block; font-size: 11px; }
        .grid div span { color: var(--muted); font-size: 11px; overflow-wrap: anywhere; }
        .grid .wide { grid-column: 1 / -1; }

        .ticks {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 3px 14px;
            margin-top: 6px;
            padding: 0;
            list-style: none;
        }

        .ticks li { font-size: 11px; }
        .ticks li::before { content: '✓'; color: var(--green); font-weight: 700; margin-right: 6px; }

        .foot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-top: 20px;
            padding: 12px 14px;
            border-radius: 10px;
            background: var(--green-soft);
            break-inside: avoid;
        }

        .agent { display: flex; align-items: center; gap: 12px; min-width: 0; }
        .agent img { width: 52px; height: 52px; border-radius: 50%; object-fit: cover; flex: none; background: #fff; }
        .agent .label { font-size: 10px; text-transform: uppercase; letter-spacing: 0.06em; color: var(--green-dark); font-weight: 600; }
        .agent strong { display: block; font-size: 14px; }
        .agent div div { font-size: 11px; color: #374151; overflow-wrap: anywhere; }

        .qr { display: flex; align-items: center; gap: 10px; flex: none; text-align: right; }
        .qr-box { width: 76px; height: 76px; padding: 4px; background: #fff; border-radius: 6px; }
        .qr-box img, .qr-box canvas { width: 100% !important; height: 100% !important; }
        .qr p { margin: 0; font-size: 10px; color: var(--muted); max-width: 150px; }
        .qr .url { color: var(--text); font-size: 9.5px; word-break: break-all; }

        @media print {
            html, body { background: #fff; }
            .toolbar { display: none; }
            .sheet { width: auto; margin: 0; padding: 0; box-shadow: none; }
        }

        @media (max-width: 640px) {
            .sheet { padding: 16px; margin: 0; }
            .title-row, .foot { flex-direction: column; align-items: flex-start; }
            .price-block, .qr { text-align: left; }
            .grid, .ticks { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .photo-main, .photo-thumbs { height: 52vw; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="primary" onclick="window.print()">{{ __('Print') }}</button>
        <button type="button" onclick="window.close()">{{ __('Close') }}</button>
    </div>

    <main class="sheet">
        <header class="head">
            <div class="brand">
                @if (theme_option('logo'))
                    <img src="{{ RvMedia::getImageUrl(theme_option('logo')) }}" alt="">
                @endif
                <span><span class="accent">{{ __('Green') }}</span> {{ __('Properties') }}</span>
            </div>
            <div class="head-meta">
                @if ($property->gem_listing_number)
                    <strong>{{ __('GREEN PROPERTIES #') }}: {{ $property->gem_listing_number }}</strong>
                @endif
                {{ __('Printed on') }} {{ now()->format('d M Y') }}
            </div>
        </header>

        <div class="title-row">
            <div>
                <h1>{{ $property->name }}</h1>
                @if ($address !== '')
                    <p class="address">{{ $address }}</p>
                @endif
            </div>
            <div class="price-block">
                <div class="price">{{ $spacedPrice($property->price, $property->currency) }}</div>
                <span class="badge badge--{{ $badgeModifier }}">{{ $badgeText }}</span>
            </div>
        </div>

        @if ($imageList)
            <div class="photos {{ $thumbs ? '' : 'photos--single' }}">
                <div class="photo-main">
                    <img src="{{ RvMedia::getImageUrl($imageList[0], null, false, RvMedia::getDefaultImage()) }}" alt="">
                </div>
                @if ($thumbs)
                    <div class="photo-thumbs">
                        @foreach ($thumbs as $thumb)
                            <img src="{{ RvMedia::getImageUrl($thumb, 'medium', false, RvMedia::getDefaultImage()) }}" alt="">
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <div class="stats">
            @if ($isHome)
                <div class="stat"><b>{{ number_format($property->number_bedroom) }}</b><span>{{ __('Bedrooms') }}</span></div>
                <div class="stat"><b>{{ number_format($property->number_bathroom) }}</b><span>{{ __('Bathrooms') }}</span></div>
            @endif
            @if ($property->square)
                <div class="stat"><b>{{ $property->square_text }}</b><span>{{ __('Area') }}</span></div>
            @endif
            @if ($property->built_in)
                <div class="stat"><b>{{ $property->built_in }}</b><span>{{ __('Built In') }}</span></div>
            @endif
            @if ($property->category)
                <div class="stat"><b>{{ __($property->category->name) }}</b><span>{{ __('Property Type') }}</span></div>
            @endif
        </div>

        @if (trim(strip_tags($property->description)) !== '')
            <section>
                <h2>{{ __('Listing Description') }}</h2>
                <div class="description">{!! clean($property->description) !!}</div>
            </section>
        @endif

        @if ($summaryItems)
            <section>
                <h2>{{ __('Property Summary') }}</h2>
                <div class="grid">
                    @foreach ($summaryItems as $label => $value)
                        <div><b>{{ $label }}</b><span>{{ $value }}</span></div>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($detailSections)
            <section>
                <h2>{{ __('Property Details') }}</h2>
                @foreach ($detailSections as $detailSection)
                    @php
                        $checks = array_filter($detailSection['items'], fn ($item) => $item['type'] === 'bool');
                        $values = array_filter($detailSection['items'], fn ($item) => $item['type'] !== 'bool');
                    @endphp
                    <h3>{{ $detailSection['label'] }}</h3>
                    @if ($values)
                        <div class="grid">
                            @foreach ($values as $item)
                                <div class="{{ $item['type'] === 'textarea' ? 'wide' : '' }}"><b>{{ $item['label'] }}</b><span>{{ $item['value'] }}</span></div>
                            @endforeach
                        </div>
                    @endif
                    @if ($checks)
                        <ul class="ticks">
                            @foreach ($checks as $item)
                                <li>{{ $item['label'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                @endforeach
            </section>
        @endif

        <footer class="foot">
            @if ($hasAgent)
                <div class="agent">
                    <img src="{{ $agentPhotoUrl }}" style="object-position: {{ $hasAgent ? ($author->photo_position ?? '50% 50%') : '50% 50%' }};" alt="">
                    <div>
                        <span class="label">{{ __('Contact') }}</span>
                        <strong>{{ $author->getFullName() }}</strong>
                        @if ($author->phone)
                            <div>{{ $author->phone }}</div>
                        @endif
                        @if ($author->email)
                            <div>{{ $author->email }}</div>
                        @endif
                    </div>
                </div>
            @else
                <div></div>
            @endif
            <div class="qr">
                <div>
                    <p>{{ __('Scan to view this listing online') }}</p>
                    <p class="url">{{ $property->url }}</p>
                </div>
                <div class="qr-box" id="listing-qr" data-url="{{ $property->url }}"></div>
            </div>
        </footer>
    </main>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" integrity="sha512-CNgIRecGo7nphbeZ04Sc13ka07paqdeTu0WR1IM4kNcpmBAUSHSQX0FslNhTDadL4O5SAGapGt4FodqL8My0mA==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script>
        (function () {
            var box = document.getElementById('listing-qr');
            try {
                if (window.QRCode && box) {
                    new QRCode(box, {
                        text: box.getAttribute('data-url'),
                        width: 140,
                        height: 140,
                        correctLevel: QRCode.CorrectLevel.M
                    });
                }
            } catch (e) {
                // The URL is printed as text anyway.
            }

            if (/[?&]noprint=1\b/.test(window.location.search)) {
                return;
            }

            // Print once every image (photos, logo, agent, QR) has settled.
            var printed = false;
            function printOnce() {
                if (!printed) {
                    printed = true;
                    window.print();
                }
            }

            function waitForImages() {
                var pending = Array.prototype.filter.call(document.images, function (img) {
                    return !img.complete;
                });
                if (!pending.length) {
                    printOnce();
                    return;
                }
                var left = pending.length;
                pending.forEach(function (img) {
                    var done = function () {
                        left -= 1;
                        if (left === 0) {
                            printOnce();
                        }
                    };
                    img.addEventListener('load', done, { once: true });
                    img.addEventListener('error', done, { once: true });
                });
            }

            window.addEventListener('load', function () {
                // qrcodejs swaps its canvas for an <img> a moment after drawing.
                setTimeout(waitForImages, 250);
            });
            // Never wait forever on a slow image.
            setTimeout(printOnce, 8000);
        })();
    </script>
</body>
</html>
