# Description Template Placeholders

Property descriptions are generated from **Description Templates** (Admin → Real Estate → Description Templates). This page lists every placeholder a template can use.

Source of truth: `platform/plugins/real-estate/src/Supports/PropertyAttributes/DescriptionTemplate.php` (core placeholders) and `AttributeRegistry.php` (property detail fields). If a field is added to the registry, it automatically becomes a placeholder; regenerate this file when that happens.

## How a template is chosen

Each template is linked to a **property type** code. When a description is generated, the lookup is:

1. the property's own type, e.g. `FLAT`
2. its group: `HOME`, `COMMERCIAL` or `PLOTS`
3. `DEFAULT`

So a type without its own template still gets its group's (or the default) text. Only published templates are used.

## When descriptions are generated

- **Step 1 (Basics & Price):** a live preview while the user fills the form. Saving Step 1 stores it.
- **Step 2 (Location & Details):** regenerated on save, so detail placeholders (`{furnishing}`, `{parking_spaces}`, …) are filled in.
- A description the user wrote by hand (only possible while the *"Allow editing the auto-generated property description"* feature flag is on) is never overwritten. Clearing the field hands it back to the template.
- Text is always generated in English; Urdu visitors get the machine translation, as for any description.

## Syntax

| Syntax | What it does | Example |
|---|---|---|
| `{token}` | Replaced with the property's value; empty if the property has none | `{bedrooms}` → `5` |
| `[ ... ]` | **Optional segment**: removed entirely if any placeholder inside it is empty | `[It has {parking_spaces} parking spaces.]` |

Use optional segments around anything that might not be filled in, so descriptions never read like *"has  parking spaces"*. Segments can't be nested.

Value formats:
- Yes/No fields give their **label** when Yes (and are empty otherwise). For example, `[{cctv} installed.]` gives "CCTV Cameras installed."
- Options give their label, for example "Semi-Furnished".
- Areas include the unit, for example "10 marla".
- Amounts include the currency.

The admin form rejects unknown placeholders.

## Core placeholders

| Placeholder | Meaning | Example |
|---|---|---|
| `{title}` | Ad title | 10 Marla Double Storey House |
| `{category}` | Property type (category name) | House |
| `{listing_type}` | Listing type: "sale" or "rent" | sale |
| `{price}` | Price with currency | Rs 52,000,000 |
| `{area}` | Area with unit (Step 1) | 10 marla |
| `{bedrooms}` | Number of bedrooms | 5 |
| `{bathrooms}` | Number of bathrooms / washrooms | 6 |
| `{floors}` | Number of floors | 2 |
| `{built_in}` | Construction year | 2015 |
| `{industry_type}` | Industry type (Industrial only) | Logistics & Supply Chain |
| `{city}` | City | Islamabad |
| `{city_area}` | City area / locality | E-11 |
| `{address}` | Full address (Step 2) | E-11, Islamabad, Pakistan |

## Property detail placeholders

These come from the per-type detail fields in wizard Step 2. A placeholder is only filled for properties whose type collects that field (see *Collected for*). On other types, it is empty.

| Placeholder | Field | Value | Collected for |
|---|---|---|---|
| `{property_name}` | Property Name | Text | Industrial |
| `{building_name}` | Building Name | Text | Building, Office, Shop, Flat |
| `{factory_name}` | Factory Name | Text | Factory |
| `{society_name}` | Society Name | Text | Residential Plot |
| `{construction_status}` | Property Status | Option | Building, Factory, Industrial, Office, Shop, Flat, House |
| `{building_type}` | Building Type | Option | Building |
| `{factory_type}` | Factory Type | Option | Factory |
| `{industrial_property_type}` | Industrial Property Type | Option | Industrial |
| `{office_type}` | Office Type | Option | Office |
| `{shop_type}` | Shop Type | Option | Shop |
| `{flat_type}` | Flat Type | Option | Flat |
| `{house_type}` | House Type | Option | House |
| `{plot_type}` | Plot Type | Option | Commercial Plot |
| `{agri_land_type}` | Land Type | Option | Agricultural Plot |
| `{shop_number}` | Shop Number | Text | Shop |
| `{flat_number}` | Flat Number | Text | Flat |
| `{plot_number}` | Plot Number | Text | Commercial Plot, Industrial Plot, Residential Plot |
| `{block_number}` | Block Number | Text | Commercial Plot, Residential Plot |
| `{floor_number}` | Floor Number | Number | Building, Office, Shop, Flat |
| `{total_building_floors}` | Total Building Floors | Number | Office, Flat |
| `{renovation_year}` | Renovation Year | Year | House |
| `{condition}` | Condition | Option | Building, Factory, Industrial, Flat, House |
| `{structure_type}` | Building Structure | Option | Building |
| `{total_land_area}` | Total Land Area | Area + unit | Building |
| `{covered_area}` | Covered Area | Area + unit | Factory, Industrial |
| `{land_area}` | Land Area | Area + unit | Factory, Industrial |
| `{plot_area}` | Total Plot Area | Area + unit | House |
| `{production_area}` | Production Area | Area + unit | Factory, Industrial |
| `{office_area}` | Office Area | Area + unit | Factory, Industrial |
| `{storage_area}` | Storage Area | Area + unit | Factory, Industrial, Shop |
| `{mezzanine_area}` | Mezzanine Area | Area + unit | Shop |
| `{ceiling_height}` | Ceiling Height | Length (ft) | Building, Factory, Industrial, Shop |
| `{front_width}` | Front Width | Length (ft) | Shop, Commercial Plot, Industrial Plot, Residential Plot |
| `{shop_depth}` | Shop Depth | Length (ft) | Shop |
| `{plot_length}` | Length | Length (ft) | Commercial Plot, Industrial Plot, Agricultural Plot, Residential Plot |
| `{plot_width}` | Width | Length (ft) | Commercial Plot, Industrial Plot, Agricultural Plot, Residential Plot |
| `{road_width}` | Road Width | Length (ft) | Building, Commercial Plot, Industrial Plot, Residential Plot |
| `{total_acres}` | Total Acres | Number | Agricultural Plot |
| `{plot_shape}` | Plot Shape | Option | Commercial Plot, Industrial Plot, Agricultural Plot, Residential Plot |
| `{floor_load_capacity}` | Floor Load Capacity | Number | Industrial |
| `{total_units}` | Total Units | Number | Building |
| `{available_units}` | Available Units | Number | Building |
| `{kitchens}` | Kitchens | Number | Flat, House |
| `{living_rooms}` | Living Rooms | Number | Flat, House |
| `{dining_rooms}` | Dining Rooms | Number | Flat, House |
| `{drawing_rooms}` | Drawing Rooms | Number | Flat, House |
| `{tv_lounges}` | TV Lounges | Number | House |
| `{store_rooms}` | Store Rooms | Number | Flat, House |
| `{servant_quarters}` | Servant Quarters | Number | House |
| `{office_rooms}` | Office Rooms | Number | Factory |
| `{staff_rooms}` | Staff Rooms | Number | Factory |
| `{cabins}` | Cabins | Number | Office |
| `{rooms}` | Rooms | Number | Office |
| `{meeting_rooms}` | Meeting Rooms | Number | Office |
| `{conference_rooms}` | Conference Rooms | Number | Office |
| `{workstations}` | Workstations | Number | Office |
| `{parking_spaces}` | Parking Spaces | Number | Building, Factory, Industrial, Office, Shop, Flat, House |
| `{basement}` | Basement | Yes/No (label when Yes) | House |
| `{reception_area}` | Reception Area | Yes/No (label when Yes) | Building, Office, Flat |
| `{waiting_area}` | Waiting Area | Yes/No (label when Yes) | Office |
| `{lobby}` | Lobby | Yes/No (label when Yes) | Building, Flat |
| `{server_room}` | Server Room | Yes/No (label when Yes) | Office |
| `{kitchen_pantry}` | Kitchen / Pantry | Yes/No (label when Yes) | Office |
| `{attached_washrooms}` | Attached Washrooms | Yes/No (label when Yes) | Office, Shop |
| `{laundry_area}` | Laundry Area | Yes/No (label when Yes) | Flat, House |
| `{balcony}` | Balcony | Yes/No (label when Yes) | Flat |
| `{terrace}` | Terrace | Yes/No (label when Yes) | Flat, House |
| `{furnishing}` | Furnishing Status | Option | Office, Flat, House |
| `{flooring_type}` | Flooring Type | Option | Flat, House |
| `{ceiling_type}` | Ceiling Type | Option | Flat, House |
| `{windows_type}` | Windows Type | Option | Flat, House |
| `{kitchen_type}` | Kitchen Type | Option | House |
| `{built_in_wardrobes}` | Built-in Wardrobes | Yes/No (label when Yes) | Flat, House |
| `{air_conditioning}` | Air Conditioning | Yes/No (label when Yes) | Building, Office, Shop, Flat, House |
| `{heating_system}` | Heating System | Yes/No (label when Yes) | Building, Office, Flat, House |
| `{lighting_system}` | Lighting System | Yes/No (label when Yes) | Office, Shop |
| `{glass_front}` | Glass Front | Yes/No (label when Yes) | Shop |
| `{shutter}` | Shutter | Yes/No (label when Yes) | Shop |
| `{display_window}` | Display Window | Yes/No (label when Yes) | Shop |
| `{signboard}` | Signboard Availability | Yes/No (label when Yes) | Shop |
| `{front_lawn}` | Front Lawn | Yes/No (label when Yes) | House |
| `{back_lawn}` | Back Lawn | Yes/No (label when Yes) | House |
| `{garden}` | Garden | Yes/No (label when Yes) | House |
| `{garage}` | Garage | Yes/No (label when Yes) | House |
| `{car_porch}` | Car Porch | Yes/No (label when Yes) | House |
| `{roof_access}` | Roof Access | Yes/No (label when Yes) | House |
| `{main_gate}` | Main Gate | Yes/No (label when Yes) | House, Residential Plot |
| `{servant_entrance}` | Servant Entrance | Yes/No (label when Yes) | House |
| `{facing_direction}` | Facing Direction | Option | House, Commercial Plot, Residential Plot |
| `{lift}` | Lift / Elevator | Yes/No (label when Yes) | Building, Office, Flat |
| `{fire_safety}` | Fire Safety System | Yes/No (label when Yes) | Building, Factory, Industrial, Office, Shop, Flat, House |
| `{cctv}` | CCTV Cameras | Yes/No (label when Yes) | Building, Factory, Industrial, Office, Shop, Flat, House |
| `{security_guards}` | Security Guards | Yes/No (label when Yes) | Building, Office, Shop, Flat, House |
| `{security_system}` | Security System | Yes/No (label when Yes) | Factory, Industrial, House |
| `{generator}` | Generator | Yes/No (label when Yes) | Building, Factory, Industrial, Office, Shop, Flat, House |
| `{solar_system}` | Solar System | Yes/No (label when Yes) | Building, Flat, House |
| `{maintenance_facilities}` | Maintenance Facilities | Yes/No (label when Yes) | Building |
| `{loading_area}` | Loading / Unloading Area | Yes/No (label when Yes) | Building, Industrial, Industrial Plot |
| `{gym}` | Gym | Yes/No (label when Yes) | Flat |
| `{swimming_pool}` | Swimming Pool | Yes/No (label when Yes) | Flat |
| `{community_hall}` | Community Hall | Yes/No (label when Yes) | Flat |
| `{play_area}` | Children's Play Area | Yes/No (label when Yes) | Flat |
| `{main_road_facing}` | Main Road Facing | Yes/No (label when Yes) | Shop, Commercial Plot, Residential Plot |
| `{mall_facing}` | Mall Facing | Yes/No (label when Yes) | Shop |
| `{production_capacity}` | Production Capacity | Text | Factory |
| `{machinery_available}` | Machinery Available | Yes/No (label when Yes) | Factory, Industrial |
| `{number_of_machines}` | Number of Machines | Number | Factory |
| `{power_load}` | Power Load | Number | Factory, Industrial, Shop, Industrial Plot |
| `{three_phase_electricity}` | Three Phase Electricity | Yes/No (label when Yes) | Factory, Industrial, Industrial Plot |
| `{ventilation_system}` | Ventilation System | Yes/No (label when Yes) | Factory, Industrial |
| `{exhaust_system}` | Exhaust System | Yes/No (label when Yes) | Factory |
| `{crane_hoist}` | Crane / Hoist | Yes/No (label when Yes) | Factory, Industrial |
| `{loading_docks}` | Loading Docks | Yes/No (label when Yes) | Factory |
| `{truck_access}` | Truck Access | Yes/No (label when Yes) | Factory, Industrial, Industrial Plot |
| `{heavy_vehicle_access}` | Heavy Vehicle Access | Yes/No (label when Yes) | Industrial Plot |
| `{waste_management}` | Waste Management | Yes/No (label when Yes) | Factory |
| `{drainage_system}` | Drainage System | Yes/No (label when Yes) | Factory, Industrial Plot |
| `{wastewater_treatment}` | Wastewater Treatment | Yes/No (label when Yes) | Factory |
| `{industrial_safety_system}` | Industrial Safety System | Yes/No (label when Yes) | Factory |
| `{industrial_zone}` | Industrial Zone | Text | Industrial, Industrial Plot |
| `{industrial_estate}` | Industrial Estate | Text | Industrial, Industrial Plot |
| `{industrial_category}` | Industrial Category | Text | Industrial Plot |
| `{permitted_industrial_use}` | Permitted Industrial Use | Text | Industrial Plot |
| `{electricity}` | Electricity | Yes/No (label when Yes) | Building, Flat, House, Commercial Plot, Industrial Plot, Agricultural Plot, Residential Plot |
| `{gas}` | Gas | Yes/No (label when Yes) | Building, Factory, Industrial, Flat, House, Commercial Plot, Industrial Plot, Residential Plot |
| `{water_supply}` | Water Supply | Yes/No (label when Yes) | Building, Factory, Industrial, Shop, Flat, House, Commercial Plot, Industrial Plot, Agricultural Plot, Residential Plot |
| `{sewerage}` | Sewerage | Yes/No (label when Yes) | Building, Flat, House, Commercial Plot, Industrial Plot, Residential Plot |
| `{internet}` | Internet | Yes/No (label when Yes) | Building, Office, Flat, House, Commercial Plot, Residential Plot |
| `{corner_plot}` | Corner Plot | Yes/No (label when Yes) | Commercial Plot, Industrial Plot, Residential Plot |
| `{park_facing}` | Park Facing | Yes/No (label when Yes) | Residential Plot |
| `{boundary_wall}` | Boundary Wall | Yes/No (label when Yes) | House, Commercial Plot, Industrial Plot, Agricultural Plot, Residential Plot |
| `{land_type}` | Land Type | Text | Commercial Plot |
| `{land_condition}` | Land Condition | Option | Commercial Plot, Agricultural Plot, Residential Plot |
| `{commercial_zoning}` | Commercial Zoning | Text | Commercial Plot |
| `{approved_usage}` | Approved Usage | Text | Commercial Plot |
| `{development_status}` | Development Status | Option | Commercial Plot, Industrial Plot, Residential Plot |
| `{possession_status}` | Possession Status | Option | Commercial Plot, Industrial Plot, Residential Plot |
| `{allowed_floors}` | Allowed Floors | Number | Residential Plot |
| `{covered_area_permission}` | Covered Area Permission | Area + unit | Residential Plot |
| `{construction_restrictions}` | Construction Restrictions | Text | Residential Plot |
| `{access_road}` | Access Road | Yes/No (label when Yes) | Agricultural Plot |
| `{fencing}` | Fencing | Yes/No (label when Yes) | Agricultural Plot |
| `{soil_type}` | Soil Type | Option | Agricultural Plot |
| `{soil_quality}` | Soil Quality | Option | Agricultural Plot |
| `{land_fertility}` | Land Fertility | Option | Agricultural Plot |
| `{current_crop}` | Current Crop Type | Text | Agricultural Plot |
| `{crop_production}` | Crop Production | Text | Agricultural Plot |
| `{orchard}` | Orchard Available | Yes/No (label when Yes) | Agricultural Plot |
| `{number_of_trees}` | Number of Trees | Number | Agricultural Plot |
| `{irrigation_system}` | Irrigation System | Option | Agricultural Plot |
| `{tube_well}` | Tube Well | Yes/No (label when Yes) | Agricultural Plot |
| `{canal_water}` | Canal Water | Yes/No (label when Yes) | Agricultural Plot |
| `{bore_water}` | Bore Water | Yes/No (label when Yes) | Agricultural Plot |
| `{water_source}` | Water Source | Option | Agricultural Plot |
| `{farmhouse}` | Farmhouse | Yes/No (label when Yes) | Agricultural Plot |
| `{storage_rooms}` | Storage Rooms | Yes/No (label when Yes) | Agricultural Plot |
| `{agricultural_equipment}` | Agricultural Equipment | Yes/No (label when Yes) | Agricultural Plot |
| `{worker_accommodation}` | Worker Accommodation | Yes/No (label when Yes) | Agricultural Plot |
| `{ownership_status}` | Ownership Status | Option | Commercial Plot, Industrial Plot, Agricultural Plot, Residential Plot |
| `{registry_status}` | Registry Status | Option | Commercial Plot, Industrial Plot, Agricultural Plot, Residential Plot |
| `{transfer_status}` | Transfer Status | Option | Residential Plot |
| `{noc_status}` | NOC Status | Option | Industrial, Commercial Plot, Industrial Plot, Residential Plot |
| `{approved_map}` | Approved Map | Option | Commercial Plot |
| `{building_permission}` | Building Permission | Option | Commercial Plot |
| `{society_approval}` | Society Approval | Option | Residential Plot |
| `{approved_building_plan}` | Approved Building Plan | Option | Residential Plot |
| `{society_documentation}` | Society Documentation | Option | Residential Plot |
| `{industrial_zoning}` | Industrial Zoning | Option | Industrial |
| `{approved_industrial_use}` | Approved Industrial Use | Option | Industrial |
| `{industrial_approval}` | Industrial Approval | Option | Industrial Plot |
| `{environmental_approval}` | Environmental Approval | Option | Industrial, Industrial Plot |
| `{land_record}` | Land Record (Fard) | Option | Agricultural Plot |
| `{mutation_status}` | Mutation (Intiqal) Status | Option | Agricultural Plot |
| `{agricultural_approval}` | Agricultural Approval | Option | Agricultural Plot |
| `{annual_property_tax}` | Annual Property Tax | Amount + currency | Building, Commercial Plot, Industrial Plot, Agricultural Plot, Residential Plot |
| `{maintenance_charges}` | Monthly Maintenance Charges | Amount + currency | Building, Office, Flat |
| `{rental_income}` | Monthly Rental Income | Amount + currency | Building |
| `{security_deposit}` | Security Deposit | Amount + currency | Building |
| `{highlights}` | Highlights | Text | All types |
| `{postal_code}` | Postal Code | Text | All types |
| `{available_from}` | Available From | Date | All types |
| `{video_url}` | Video Link | Link | All types |
| `{virtual_tour_url}` | Virtual Tour Link | Link | All types |
| `{viewing_options}` | Viewing | Options list | All types |
| `{viewing_schedule}` | Viewing Schedule | Text | All types |

## Old placeholders

Existing templates were converted automatically by migration `2026_12_05_140000_description_templates_by_category_code`. The old codes are still understood if they appear in a template.

| Old | New |
|---|---|
| `$a` | `{bedrooms}` |
| `$b` | `{bathrooms}` |
| `$c $e` / `$c` | `{area}` (value and unit together) |
| `$d` | `{listing_type}` |
| `$e` | removed (unit is part of `{area}`) |
| `$f` | `{category}` |
| `$g` | `{floors}` |

## Example

```text
{category} for {listing_type}[ in {city_area}][, {city}].[ It covers {area}.][ It has {bedrooms} bedrooms and {bathrooms} bathrooms.][ Furnishing: {furnishing}.][ {cctv} installed.][ {highlights}] Get in touch to arrange a viewing.
```

For a house with CCTV and no furnishing status set, this gives:

> House for sale in E-11, Islamabad. It covers 10 marla. It has 5 bedrooms and 6 bathrooms. CCTV Cameras installed. Get in touch to arrange a viewing.
