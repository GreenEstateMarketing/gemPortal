<style>
    #map-container {
        position: relative;
        height: 400px;
    }

    #map {
        position: relative;
        height: 100%;
        width: 100%;
    }

    /* Delete-shape button, bottom left of the map */
    .agent-map-delete {
        margin: 0 0 14px 10px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 15px 8px 12px;
        border: 0;
        border-radius: 20px;
        background: #fff;
        color: #c0392b;
        font-family: inherit;
        font-size: 13px;
        font-weight: 600;
        line-height: 1;
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.3);
        cursor: pointer;
        transition: background-color 0.15s, color 0.15s, box-shadow 0.15s;
    }

    .agent-map-delete svg {
        width: 16px;
        height: 16px;
        flex: none;
    }

    .agent-map-delete:not(.is-idle):hover {
        background: #e74c3c;
        color: #fff;
        box-shadow: 0 3px 10px rgba(231, 76, 60, 0.4);
    }

    .agent-map-delete.is-idle {
        color: #9aa0a6;
        cursor: default;
    }

    /* Boundary status, top left, with its action button */
    .agent-map-badge {
        margin: 10px;
        padding: 7px 10px;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        max-width: 360px;
        background: #fff;
        border-radius: 6px;
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.3);
        font-size: 12px;
    }

    .agent-map-badge button {
        padding: 4px 10px;
        border: 1px solid #2e8b22;
        border-radius: 14px;
        background: #fff;
        color: #2e8b22;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
    }

    .agent-map-badge button:hover {
        background: #2e8b22;
        color: #fff;
    }

    /* Floating redo button style (extra specific for visibility) */
    #floating-redo {
        position: absolute;
        bottom: 15px;
        right: 60px;
        z-index: 9999;
        display: none;
    }
</style>

@if (setting('google_map_api_key'))
    <label class="text-capitalize control-label">Mark areas for agent</label>
    <div id="map-container">
        <div id="map"></div>
        <!-- Floating Redo Button -->
{{--        <button id="floating-redo" type="button" class="map-control" title="Undo last point">⤺</button>--}}
    </div>
@endif

<script async
src="https://maps.googleapis.com/maps/api/js?key={{ setting('google_map_api_key') }}&libraries=places,geometry,drawing&v=3.64&callback=initMap">
</script>

<script>
    let map, selectedShape;
    let shapesArray = [];
    let currentPolygon = null;
    let currentPath = null;
    let drawingListener = null;
    let drawingManager = null;
    let deleteButton = null;

    function convertArray(array) {
        if (array.type === "Polygon" && array.coordinates) {
            return [array.coordinates[0].map(coord => ({ lat: coord[1], lng: coord[0] }))];
        } else if (array.type === "MultiPolygon" && array.coordinates) {
            return array.coordinates.map(polygon => polygon[0].map(coord => ({ lat: coord[1], lng: coord[0] })));
        } else if (Array.isArray(array)) {
            const isNestedTwice = Array.isArray(array[0][0][0]);
            return isNestedTwice
                ? array.map(polygon => polygon.map(coord => ({ lat: coord[1], lng: coord[0] })))
                : [array.map(coord => ({ lat: coord[1], lng: coord[0] }))];
        } else {
            return [];
        }
    }

    // Keep agent_area in step when a shape's corners are dragged.
    function watchPath(shape) {
        const path = shape.getPath();
        ['set_at', 'insert_at', 'remove_at'].forEach(event => google.maps.event.addListener(path, event, updateCoordArray));
    }

    function setSelection(shape) {
        clearSelection();
        selectedShape = shape;
        selectedShape.setEditable(true);
        refreshDeleteButton();
    }

    function clearSelection() {
        if (selectedShape) {
            selectedShape.setEditable(false);
            selectedShape = null;
        }
        refreshDeleteButton();
    }

    // Zoom is by mouse wheel / pinch (gestureHandling "greedy"); the only
    // custom control is "Delete shape", bottom left.
    function addCustomControls() {
        deleteButton = document.createElement('button');
        deleteButton.type = 'button';
        deleteButton.className = 'agent-map-delete';
        deleteButton.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            + '<path d="M3 6h18"/><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>';
        const label = document.createElement('span');
        label.textContent = boundaryText.delete;
        deleteButton.appendChild(label);
        deleteButton.addEventListener('click', removeSelectedPolygon);
        map.controls[google.maps.ControlPosition.LEFT_BOTTOM].push(deleteButton);
        refreshDeleteButton();
    }

    function refreshDeleteButton() {
        if (deleteButton) {
            deleteButton.classList.toggle('is-idle', !selectedShape);
            deleteButton.title = selectedShape ? '' : boundaryText.deleteHint;
        }
    }

    function removeSelectedPolygon() {
        if (selectedShape) {
            selectedShape.setMap(null);
            shapesArray = shapesArray.filter(shape => shape !== selectedShape);
            selectedShape = null;
            refreshDeleteButton();
            updateCoordArray();
        } else {
            setBadge(boundaryText.deleteHint);
        }
    }

    function updateCoordArray() {
        const coordArray = shapesArray.map(shape => {
            const path = shape.getPath();
            return Array.from({ length: path.getLength() }, (_, i) => ({
                lat: path.getAt(i).lat(),
                lng: path.getAt(i).lng(),
            }));
        });

        $('input[name="agent_area"]').val(JSON.stringify(coordArray, null, 1));
        $('input[name="agent_area_edit"]').val(JSON.stringify(coordArray, null, 1));
    }

    function drawExistingPolygons(data) {
        const polygons = convertArray(data);
        const bounds = new google.maps.LatLngBounds();

        polygons.forEach(path => {
            const polygon = new google.maps.Polygon({
                paths: path,
                strokeColor: "#FF0000",
                strokeOpacity: 0.8,
                strokeWeight: 2,
                fillColor: "#FF0000",
                fillOpacity: 0.35,
                editable: false,
                clickable: true
            });
            polygon.setMap(map);
            polygon.origin = 'saved';
            watchPath(polygon);
            shapesArray.push(polygon);

            google.maps.event.addListener(polygon, "click", () => setSelection(polygon));
            path.forEach(coord => bounds.extend(coord));
        });

        if (!bounds.isEmpty()) {
            map.fitBounds(bounds);
        }

        updateCoordArray();
    }

    // --- Updated redo button functions ---

    function createRedoButton() {
        const redoBtn = document.getElementById("floating-redo");
        if (redoBtn) {
            redoBtn.style.display = "block";
            redoBtn.onclick = () => {
                if (currentPath && currentPath.getLength() > 0) {
                    currentPath.pop();
                }
            };
        }
    }

    function removeRedoButton() {
        const redoBtn = document.getElementById("floating-redo");
        if (redoBtn) {
            redoBtn.style.display = "none";
            redoBtn.onclick = null;
        }
    }

    function initDrawingManager() {
        drawingManager = new google.maps.drawing.DrawingManager({
            drawingControl: true,
            drawingControlOptions: {
                position: google.maps.ControlPosition.TOP_CENTER,
                drawingModes: [google.maps.drawing.OverlayType.POLYGON],
            },
            polygonOptions: {
                fillColor: "#ffff00",
                fillOpacity: 1,
                strokeWeight: 5,
                clickable: true,
                editable: true,
                zIndex: 1,
            },
        });
        drawingManager.setMap(map);

        google.maps.event.addListener(drawingManager, "overlaycomplete", (event) => {
            if (event.type === google.maps.drawing.OverlayType.POLYGON) {
                if (drawingListener) {
                    google.maps.event.removeListener(drawingListener);
                    drawingListener = null;
                }
                // removeRedoButton();

                const shape = event.overlay;
                shape.type = event.type;
                shape.origin = 'drawn';
                watchPath(shape);
                google.maps.event.addListener(shape, "click", () => setSelection(shape));
                shapesArray.push(shape);
                setSelection(shape);
                updateCoordArray();
            }
        });

        google.maps.event.addListener(drawingManager, "drawingmode_changed", (mode) => {
            const currentMode = drawingManager.getDrawingMode();
            // createRedoButton();
            if (currentMode === google.maps.drawing.OverlayType.POLYGON) {
                if (drawingListener) {
                    google.maps.event.removeListener(drawingListener);
                    drawingListener = null;
                }

                currentPolygon = new google.maps.Polygon({
                    strokeColor: "#0000FF",
                    strokeOpacity: 0.8,
                    strokeWeight: 2,
                    fillColor: "#0000FF",
                    fillOpacity: 0.35,
                    editable: true,
                    map: map,
                });

                currentPath = currentPolygon.getPath();

                drawingListener = google.maps.event.addListener(map, "click", function (e) {
                    currentPath.push(e.latLng);
                });

                google.maps.event.addListener(currentPolygon, "dblclick", function (e) {
                    google.maps.event.removeListener(drawingListener);
                    drawingListener = null;
                    // removeRedoButton();
                    currentPolygon.origin = 'drawn';
                watchPath(currentPolygon);
                    shapesArray.push(currentPolygon);
                    google.maps.event.addListener(currentPolygon, "click", () => setSelection(currentPolygon));
                    setSelection(currentPolygon);
                    updateCoordArray();
                    currentPolygon = null;
                    currentPath = null;
                });
            } else {
                if (drawingListener) {
                    google.maps.event.removeListener(drawingListener);
                    drawingListener = null;
                }
                // removeRedoButton();
                if (currentPolygon) {
                    currentPolygon.setMap(null);
                    currentPolygon = null;
                    currentPath = null;
                }
            }
        });
    }

    // ------------------------------------------------------------------
    // The map follows the Country / State / City / City Area inputs: it
    // zooms to the narrowest one picked and draws its outline (from
    // OpenStreetMap via account.location-boundary, else Google's box for
    // the place) as the agent's coverage area. Those "auto" shapes are
    // replaced on the next pick; hand-drawn shapes are kept. An agent's
    // saved area is only replaced after a confirm. "Remove & draw my own"
    // drops the boundary and switches to hand drawing: from then on a pick
    // only zooms, until "Use the boundary instead".
    // ------------------------------------------------------------------
    const boundaryUrl = @json(route('account.location-boundary'));
    const boundaryText = {
        finding: @json(__('Finding the boundary…')),
        osm: @json(__('Boundary from OpenStreetMap - adjust it if needed.')),
        box: @json(__('Approximate area - adjust it if needed.')),
        none: @json(__('Couldn\'t find a boundary for :place - draw it by hand.')),
        replace: @json(__('Replace the coverage area with the boundary of :place?')),
        drawOwn: @json(__('Remove & draw my own')),
        drawing: @json(__('Click on the map to draw the area, double-click to finish.')),
        useBoundary: @json(__('Use the boundary instead')),
        delete: @json(__('Delete shape')),
        deleteHint: @json(__('Click a shape on the map first, then delete it.')),
    };
    let geocoder = null;
    let boundaryBadge = null;
    let boundarySeq = 0;
    let boundaryTimer = null;
    let locationTouched = false;
    let manualArea = false;

    function selectedText(name) {
        const option = $('select[name="' + name + '"] option:selected').filter(function () { return this.value !== ''; });
        return option.length ? $.trim(option.first().text()) : '';
    }

    // The narrowest filled level, as one or more lookups ("narrowest first" name lists).
    function locationTargets() {
        const country = selectedText('country_id');
        const state = selectedText('state_id');
        const city = selectedText('city_id');
        const areas = $('select[name="city_area_id[]"] option:selected')
            .map(function () { return $.trim($(this).text()); }).get().filter(Boolean);

        if (areas.length && city) {
            return areas.map(area => ({ label: area, params: { area, city, state, country } }));
        }
        if (city) {
            return [{ label: city, params: { city, state, country } }];
        }
        if (state) {
            return [{ label: state, params: { state, country } }];
        }
        if (country) {
            return [{ label: country, params: { country } }];
        }
        return [];
    }

    // action: optional { label, onClick } button after the text.
    function setBadge(text, action) {
        if (!boundaryBadge) {
            boundaryBadge = document.createElement('div');
            boundaryBadge.className = 'agent-map-badge';
            boundaryBadge.appendChild(document.createElement('span'));
            const button = document.createElement('button');
            button.type = 'button';
            boundaryBadge.appendChild(button);
            map.controls[google.maps.ControlPosition.TOP_LEFT].push(boundaryBadge);
        }
        const button = boundaryBadge.querySelector('button');
        boundaryBadge.querySelector('span').textContent = text || '';
        button.textContent = action ? action.label : '';
        button.onclick = action ? action.onClick : null;
        button.style.display = action ? '' : 'none';
        boundaryBadge.style.display = text ? 'flex' : 'none';
    }

    function drawOwnArea() {
        manualArea = true;
        clearShapes(['auto']);
        updateCoordArray();
        if (drawingManager) {
            drawingManager.setDrawingMode(google.maps.drawing.OverlayType.POLYGON);
        }
        setBadge(boundaryText.drawing, { label: boundaryText.useBoundary, onClick: useBoundary });
    }

    function useBoundary() {
        manualArea = false;
        if (drawingManager) {
            drawingManager.setDrawingMode(null);
        }
        followLocation(true);
    }

    function boxRing(bounds) {
        const ne = bounds.getNorthEast();
        const sw = bounds.getSouthWest();
        return [
            { lat: ne.lat(), lng: sw.lng() }, { lat: ne.lat(), lng: ne.lng() },
            { lat: sw.lat(), lng: ne.lng() }, { lat: sw.lat(), lng: sw.lng() },
        ];
    }

    // One place: the server's OSM outline / box, else Google's box for it.
    function lookupBoundary(target) {
        return $.getJSON(boundaryUrl, target.params).then(function (response) {
            const data = (response && response.data) || {};
            if (data.source && data.rings && data.rings.length) {
                return { source: data.source, rings: data.rings.map(ring => ring.map(p => ({ lat: p[0], lng: p[1] }))) };
            }
            return googleBox(target);
        }, function () {
            return googleBox(target);
        });
    }

    function googleBox(target) {
        const deferred = $.Deferred();
        geocoder = geocoder || new google.maps.Geocoder();
        const address = ['area', 'city', 'state', 'country'].map(k => target.params[k]).filter(Boolean).join(', ');
        geocoder.geocode({ address }, function (results, status) {
            const geometry = status === 'OK' && results[0] ? results[0].geometry : null;
            const bounds = geometry ? (geometry.bounds || geometry.viewport) : null;
            deferred.resolve(bounds ? { source: 'box', rings: [boxRing(bounds)] } : { source: null, rings: [] });
        });
        return deferred.promise();
    }

    function clearShapes(origins) {
        shapesArray = shapesArray.filter(function (shape) {
            if (origins.indexOf(shape.origin) !== -1) {
                shape.setMap(null);
                if (selectedShape === shape) {
                    selectedShape = null;
                }
                return false;
            }
            return true;
        });
        refreshDeleteButton();
    }

    function drawAutoShapes(results) {
        const bounds = new google.maps.LatLngBounds();
        results.forEach(function (result) {
            result.rings.forEach(function (ring) {
                const polygon = new google.maps.Polygon({
                    paths: ring,
                    strokeColor: '#2e8b22',
                    strokeOpacity: 0.9,
                    strokeWeight: 2,
                    fillColor: '#2e8b22',
                    fillOpacity: 0.18,
                    editable: false,
                    clickable: true,
                    map: map,
                });
                polygon.origin = 'auto';
                watchPath(polygon);
                google.maps.event.addListener(polygon, 'click', () => setSelection(polygon));
                shapesArray.push(polygon);
                ring.forEach(p => bounds.extend(p));
            });
        });
        if (!bounds.isEmpty()) {
            map.fitBounds(bounds);
        }
        updateCoordArray();
    }

    // drawBoundary=false (page load): only zoom to the location.
    function followLocation(drawBoundary) {
        const targets = locationTargets();
        if (!map || !targets.length) {
            return;
        }
        const seq = ++boundarySeq;
        const label = targets.map(t => t.label).join(', ');

        if (manualArea) {
            drawBoundary = false;
        }

        if (drawBoundary && shapesArray.some(shape => shape.origin === 'saved')) {
            if (!window.confirm(boundaryText.replace.replace(':place', label))) {
                drawBoundary = false;
            }
        }

        setBadge(boundaryText.finding);

        // One at a time - each uncached place is a request to OpenStreetMap.
        const results = [];
        targets.reduce(function (chain, target) {
            return chain.then(function () {
                return lookupBoundary(target).then(function (result) {
                    results.push(result);
                });
            });
        }, $.Deferred().resolve().promise()).then(function () {
            if (seq !== boundarySeq) {
                return; // a newer pick is in progress
            }
            const found = results.filter(result => result.source);
            if (!found.length) {
                setBadge(boundaryText.none.replace(':place', label));
                return;
            }
            if (drawBoundary) {
                clearShapes(['auto', 'saved']);
                drawAutoShapes(found);
                setBadge(found.some(result => result.source === 'osm') ? boundaryText.osm : boundaryText.box,
                    { label: boundaryText.drawOwn, onClick: drawOwnArea });
            } else {
                const bounds = new google.maps.LatLngBounds();
                found.forEach(result => result.rings.forEach(ring => ring.forEach(p => bounds.extend(p))));
                map.fitBounds(bounds);
                if (manualArea) {
                    setBadge(boundaryText.drawing, { label: boundaryText.useBoundary, onClick: useBoundary });
                } else {
                    setBadge('');
                }
            }
        });
    }

    $(document).on('change', 'select[name="country_id"], select[name="state_id"], select[name="city_id"], select[name="city_area_id[]"]', function () {
        locationTouched = true;
        clearTimeout(boundaryTimer);
        boundaryTimer = setTimeout(() => followLocation(true), 400);
    });

    function setUpMap(center, zoom) {
        map = new google.maps.Map(document.getElementById("map"), {
            center,
            zoom,
            zoomControl: false,
            gestureHandling: 'greedy', // mouse wheel zooms without Ctrl
        });

        addCustomControls();
        initDrawingManager();

        const apCoordsVal = $('[name="agent_area_edit"]').val();
        if (apCoordsVal) {
            const data = JSON.parse(apCoordsVal);
            drawExistingPolygons(data);
        }

        // No saved area yet (new agent, or a redisplay after an error): start
        // at the location already filled in, without drawing over anything.
        if (locationTouched) {
            followLocation(true);
        } else if (!shapesArray.length) {
            followLocation(false);
        }
    }

    function initMap() {
        const pakistan = { lat: 30.3753, lng: 69.3451 };

        if (!navigator.geolocation) {
            setUpMap(pakistan, 5);
            return;
        }

        navigator.geolocation.getCurrentPosition(
            (position) => setUpMap({ lat: position.coords.latitude, lng: position.coords.longitude }, 8),
            () => setUpMap(pakistan, 5),
            { timeout: 8000 }
        );
    }

    window.initMap = initMap;
</script>
