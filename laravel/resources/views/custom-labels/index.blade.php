<x-layouts.app title="Custom Labels · Master India">
    <section class="label-hero">
        <div>
            <p class="eyebrow">Admin design studio</p>
            <h1>Custom Labels</h1>
            <p>Create reusable labels with exact dimensions, borders and smoothly positioned attributes.</p>
        </div>
        <div class="label-hero-badge"><span>{{ $labels->total() }}</span><small>Saved designs</small></div>
    </section>

    <form
        id="label-designer-form"
        class="label-designer"
        method="POST"
        action="{{ route('custom-labels.store') }}"
        data-create-action="{{ route('custom-labels.store') }}"
        data-initial-elements="{{ json_encode(json_decode(old('elements', '[]'), true) ?: []) }}"
    >
        @csrf
        <div data-label-method></div>
        <input type="hidden" name="elements" value="{{ old('elements') }}" data-label-elements>

        <header class="label-designer-head">
            <div>
                <span class="label-step">01</span>
                <div><strong data-label-form-title>Create label design</strong><small>Set the name and physical format</small></div>
            </div>
            <div class="label-main-fields">
                <label><span>Label name</span><input name="name" value="{{ old('name') }}" required maxlength="100" placeholder="e.g. Baby Coil Dispatch"></label>
                <label><span>Format</span>
                    <select name="label_size" data-label-size>
                        @foreach($sizes as $key => [$width, $height])
                            <option value="{{ $key }}" @selected(old('label_size', '100x100') === $key)>{{ $width }} × {{ $height }} mm</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </header>

        <div class="label-studio-grid">
            <aside class="label-toolbox">
                <div class="label-panel-title"><span class="label-step">02</span><div><strong>Attributes</strong><small>Drag onto the label</small></div></div>
                <div class="label-attribute-list">
                    <button type="button" draggable="true" data-label-attribute="custom_text" data-attribute-name="Label" data-attribute-value="Custom text"><b>T</b><span>Custom Text<small>Label Custom text</small></span><i>⋮⋮</i></button>
                    <button type="button" draggable="true" data-label-attribute="product_name" data-attribute-name="Product" data-attribute-value="Baby Coil 250 mm"><b>P</b><span>Product Name<small>Product Baby Coil 250 mm</small></span><i>⋮⋮</i></button>
                    <button type="button" draggable="true" data-label-attribute="batch_number" data-attribute-name="Batch No." data-attribute-value="BATCH-0001"><b>#</b><span>Batch Number<small>Batch No. BATCH-0001</small></span><i>⋮⋮</i></button>
                    <button type="button" draggable="true" data-label-attribute="serial_number" data-attribute-name="Sr. No." data-attribute-value="01MC2608131"><b>S</b><span>Serial Number<small>Complete generated coil ID</small></span><i>⋮⋮</i></button>
                    <button type="button" draggable="true" data-label-attribute="weight" data-attribute-name="Net Weight" data-attribute-value="250.000 kg"><b>W</b><span>Net Weight<small>Net Weight 250.000 kg</small></span><i>⋮⋮</i></button>
                    <button type="button" draggable="true" data-label-attribute="variant" data-attribute-name="Variant" data-attribute-value="Clean 1000 Series"><b>V</b><span>Variant<small>Variant Clean 1000 Series</small></span><i>⋮⋮</i></button>
                    <button type="button" draggable="true" data-label-attribute="material" data-attribute-name="Material" data-attribute-value="Aluminium Coil Scrap"><b>M</b><span>Material<small>Material Aluminium Coil Scrap</small></span><i>⋮⋮</i></button>
                    <button type="button" draggable="true" data-label-attribute="production_line" data-attribute-name="Production Line" data-attribute-value="Line 01 · Slitting"><b>L</b><span>Production Line<small>Production Line Line 01</small></span><i>⋮⋮</i></button>
                    <button type="button" draggable="true" data-label-attribute="date" data-attribute-name="Date" data-attribute-value="{{ now()->format('d M Y') }}"><b>D</b><span>Date<small>Date {{ now()->format('d M Y') }}</small></span><i>⋮⋮</i></button>
                    <button type="button" draggable="true" data-label-attribute="barcode" data-attribute-name="Barcode" data-attribute-value="001245"><b>▥</b><span>Barcode<small>Compact coil ID</small></span><i>⋮⋮</i></button>
                    @if($productParameters->isNotEmpty())
                        <div class="label-attribute-group"><span>Baby Coil Parameters</span><small>Automatically loaded from products</small></div>
                        @foreach($productParameters as $parameterName)
                            <button type="button" draggable="true" data-label-attribute="product_parameter_{{ substr(md5(mb_strtolower(trim($parameterName))), 0, 16) }}" data-attribute-name="{{ $parameterName }}" data-attribute-value=""><b>{{ strtoupper(mb_substr($parameterName, 0, 1)) }}</b><span>{{ $parameterName }}<small>Value entered from app</small></span><i>⋮⋮</i></button>
                        @endforeach
                    @endif
                </div>
                <p class="label-drag-hint">Tip: click an attribute to add it, or drag it directly to the required position.</p>
            </aside>

            <section class="label-workbench">
                <div class="label-workbench-bar">
                    <div><span class="status-dot"></span><strong>Live canvas</strong><small data-canvas-dimensions>100 × 100 mm</small></div>
                    <button type="button" class="button ghost small" data-clear-label>Clear canvas</button>
                </div>
                <div class="label-canvas-stage">
                    <div class="label-ruler horizontal"><span>0</span><span>25</span><span>50</span><span>75</span><span>100</span></div>
                    <div class="label-canvas" data-label-canvas aria-label="Draggable label design canvas"></div>
                    <div class="label-canvas-empty" data-label-empty>Drag attributes here</div>
                </div>
                <p class="label-canvas-help">Select and drag any attribute to reposition it. Positions are saved with the design.</p>
            </section>

            <aside class="label-properties">
                <div class="label-panel-title"><span class="label-step">03</span><div><strong>Properties</strong><small>Fine-tune the design</small></div></div>
                <div class="label-property-section">
                    <h3>Label appearance</h3>
                    <label class="field"><span>Border style</span>
                        <select name="border_style" data-border-style>
                            @foreach(['solid' => 'Solid', 'dashed' => 'Dashed', 'dotted' => 'Dotted', 'double' => 'Double', 'none' => 'No border'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('border_style', 'solid') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field"><span>Border width</span><div class="range-field"><input type="range" name="border_width" min="0" max="6" value="{{ old('border_width', 1) }}" data-border-width><output data-border-width-output>{{ old('border_width', 1) }} px</output></div></label>
                    <div class="color-fields">
                        <label><span>Border</span><input type="color" name="border_color" value="{{ old('border_color', '#172033') }}" data-border-color></label>
                        <label><span>Background</span><input type="color" name="background_color" value="{{ old('background_color', '#ffffff') }}" data-background-color></label>
                    </div>
                </div>

                <div class="label-property-section label-element-properties" data-element-properties hidden>
                    <h3>Selected attribute</h3>
                    <label class="field"><span>Attribute name</span><input type="text" maxlength="50" placeholder="e.g. Net Weight" data-element-name></label>
                    <label class="field"><span>Attribute value</span><input type="text" maxlength="120" placeholder="e.g. 250.000 kg" data-element-value></label>
                    <label class="field"><span>Font size</span><div class="range-field"><input type="range" min="8" max="48" value="14" data-element-font-size><output data-font-size-output>14 px</output></div></label>
                    <label class="field"><span>Element width</span><div class="range-field"><input type="range" min="10" max="100" value="50" data-element-width><output data-element-width-output>50%</output></div></label>
                    <div class="property-two">
                        <label class="field"><span>Weight</span><select data-element-weight><option value="400">Regular</option><option value="600">Semi bold</option><option value="700">Bold</option><option value="800">Extra bold</option></select></label>
                        <label class="field"><span>Alignment</span><select data-element-align><option value="left">Left</option><option value="center">Centre</option><option value="right">Right</option></select></label>
                    </div>
                    <button type="button" class="button danger-outline wide" data-remove-element>Remove attribute</button>
                </div>
                <div class="label-selection-empty" data-selection-empty><span>↖</span><strong>Select an attribute</strong><p>Click an item on the canvas to edit its text and styling.</p></div>
            </aside>
        </div>

        <footer class="label-designer-footer">
            <button type="button" class="button ghost" data-new-label>New design</button>
            <div><span data-save-status>Changes are ready to save</span><button class="button primary" data-save-label>Save label design</button></div>
        </footer>
    </form>

    <section class="saved-labels">
        <div class="saved-labels-head"><div><p class="eyebrow">Label library</p><h2>Saved label designs</h2></div><span>{{ $labels->total() }} total</span></div>
        <div class="saved-label-grid">
            @forelse($labels as $label)
                @php
                    $record = [
                        'id' => $label->id, 'name' => $label->name,
                        'label_size' => $label->width_mm.'x'.$label->height_mm,
                        'border_style' => $label->border_style, 'border_width' => $label->border_width,
                        'border_color' => $label->border_color, 'background_color' => $label->background_color,
                        'elements' => $label->elements,
                        'update_url' => route('custom-labels.update', $label),
                    ];
                @endphp
                <article class="saved-label-card">
                    <div class="saved-label-preview">
                        <div class="saved-label-paper" style="aspect-ratio:{{ $label->width_mm }}/{{ $label->height_mm }};border:{{ $label->border_width }}px {{ $label->border_style }} {{ $label->border_color }};background:{{ $label->background_color }}">
                            @foreach($label->elements as $element)
                                <span class="{{ $element['type'] === 'barcode' ? 'is-barcode' : '' }}" style="left:{{ $element['x'] }}%;top:{{ $element['y'] }}%;width:{{ $element['width'] }}%;font-size:{{ max(5, min(10, $element['font_size'] / 2.4)) }}px;font-weight:{{ $element['font_weight'] }};text-align:{{ $element['text_align'] }}" aria-label="{{ $element['type'] === 'barcode' ? 'Barcode '.$element['value'] : '' }}">{{ $element['type'] === 'barcode' ? '' : (isset($element['attribute_name'], $element['value']) ? ($element['value'] !== '' ? trim($element['attribute_name'].' '.$element['value']) : $element['attribute_name']) : $element['text']) }}</span>
                            @endforeach
                        </div>
                    </div>
                    <div class="saved-label-meta">
                        <div><strong>{{ $label->name }}</strong><span>{{ $label->width_mm }} × {{ $label->height_mm }} mm · {{ count($label->elements) }} attributes</span></div>
                        <span class="status-badge active"><i></i>Saved</span>
                    </div>
                    <div class="saved-label-actions">
                        <small>Updated {{ $label->updated_at->format('d M Y') }}</small>
                        <div>
                            <a href="{{ route('custom-labels.print', $label) }}" target="_blank" rel="noopener" class="button primary small">Print</a>
                            <button type="button" class="button secondary small" data-edit-label data-label-record="{{ json_encode($record) }}">Edit</button>
                            <form method="POST" action="{{ route('custom-labels.destroy', $label) }}" class="inline" data-confirm-form>@csrf @method('DELETE')<button class="icon-button danger" title="Delete {{ $label->name }}">×</button></form>
                        </div>
                    </div>
                </article>
            @empty
                <div class="label-library-empty"><span>L</span><h3>No saved labels yet</h3><p>Design your first label above and it will appear here.</p></div>
            @endforelse
        </div>
        <div class="pagination-wrap">{{ $labels->links() }}</div>
    </section>
</x-layouts.app>
