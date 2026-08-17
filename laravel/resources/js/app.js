import './bootstrap';

const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

function openDrawer(id = 'create-drawer') {
    const drawer = document.getElementById(id);
    if (!drawer) return;
    drawer.classList.add('open');
    drawer.setAttribute('aria-hidden', 'false');
    $('.drawer-backdrop')?.classList.add('open');
    document.body.classList.add('drawer-open');
    setTimeout(() => $('input:not([type="hidden"]), select', drawer)?.focus(), 120);
}

function closeDrawer() {
    $$('.drawer.open').forEach((drawer) => { drawer.classList.remove('open'); drawer.setAttribute('aria-hidden', 'true'); });
    $('.drawer-backdrop')?.classList.remove('open');
    document.body.classList.remove('drawer-open');
}

$$('[data-drawer-open]').forEach((button) => button.addEventListener('click', () => openDrawer(button.dataset.drawerOpen)));
$$('[data-drawer-close]').forEach((button) => button.addEventListener('click', closeDrawer));
document.addEventListener('keydown', (event) => { if (event.key === 'Escape') closeDrawer(); });

const sidebar = $('#sidebar');
const sidebarOverlay = $('#sidebar-overlay');
$('[data-sidebar-open]')?.addEventListener('click', () => { sidebar?.classList.add('open'); sidebarOverlay?.classList.add('open'); });
$$('[data-sidebar-close]').forEach((button) => button.addEventListener('click', () => { sidebar?.classList.remove('open'); sidebarOverlay?.classList.remove('open'); }));

const collapseButton = $('[data-sidebar-collapse]');
const applySidebarState = (collapsed) => {
    sidebar?.classList.toggle('collapsed', collapsed);
    document.body.classList.toggle('sidebar-collapsed', collapsed);
    if (collapseButton) {
        collapseButton.textContent = collapsed ? '›' : '‹';
        collapseButton.setAttribute('aria-label', collapsed ? 'Expand navigation' : 'Collapse navigation');
        collapseButton.title = collapsed ? 'Expand navigation' : 'Collapse navigation';
    }
};
if (window.matchMedia('(min-width: 901px)').matches) applySidebarState(localStorage.getItem('master-india-sidebar') === 'collapsed');
collapseButton?.addEventListener('click', () => {
    const collapsed = !sidebar?.classList.contains('collapsed');
    applySidebarState(collapsed);
    localStorage.setItem('master-india-sidebar', collapsed ? 'collapsed' : 'expanded');
});

$$('a.nav-item').forEach((link) => link.addEventListener('click', () => {
    if (link.origin === window.location.origin && !link.classList.contains('active')) document.body.classList.add('page-navigating');
}));

$$('[data-dismiss]').forEach((button) => button.addEventListener('click', () => button.closest('.toast')?.remove()));
setTimeout(() => $$('.toast.success').forEach((toast) => toast.remove()), 5000);

$$('[data-confirm-form]').forEach((form) => form.addEventListener('submit', (event) => {
    if (!confirm('Delete this record? Linked records will be protected and may be deactivated instead.')) event.preventDefault();
}));

function setEditMode(form, record, action, title) {
    form.action = action;
    $('[data-method-slot]', form).innerHTML = '<input type="hidden" name="_method" value="PUT">';
    $('[data-form-title]', form).textContent = title;
    $('[data-submit-label]', form).textContent = 'Save changes';
    $('[data-another-button]', form)?.classList.add('hidden');
    const passwordField = form.elements.namedItem('password');
    if (passwordField?.type === 'password') {
        passwordField.required = false;
        passwordField.value = '';
    }
    Object.entries(record).forEach(([key, value]) => {
        const field = form.elements.namedItem(key);
        if (!field) return;
        if (field instanceof RadioNodeList) return;
        if (field.type === 'checkbox') field.checked = Boolean(value);
        else field.value = value ?? '';
    });
}

$$('[data-edit-record]').forEach((button) => button.addEventListener('click', () => {
    const form = $('[data-master-form]');
    setEditMode(form, JSON.parse(button.dataset.record), button.dataset.action, 'Edit record');
    openDrawer();
}));

let parameterIndex = 0;
function addParameter(parameter = {}) {
    const list = $('[data-parameter-list]'); if (!list) return;
    const index = parameterIndex++;
    const values = String(parameter.value || '').split(',').map((value) => value.trim()).filter(Boolean);
    const inputType = parameter.input_type === 'manual' ? 'manual' : 'select';
    const row = document.createElement('div'); row.className = 'parameter-row multi-value-parameter';
    row.innerHTML = `<div class="parameter-input-block"><label>Parameter name</label><input name="parameters[${index}][name]" placeholder="e.g. Thickness / MTR" value="${escapeHtml(parameter.name || '')}"></div><div class="parameter-input-block"><label>Input type</label><select name="parameters[${index}][input_type]" data-parameter-input-type><option value="select"${inputType === 'select' ? ' selected' : ''}>Choose from values</option><option value="manual"${inputType === 'manual' ? ' selected' : ''}>Manual entry in app</option></select></div><div class="parameter-value-block" data-parameter-value-block><label>Allowed values</label><div class="parameter-value-chips" data-parameter-value-chips></div><div class="parameter-value-entry"><input type="text" data-parameter-value-entry placeholder="Type a value"><button type="button" class="parameter-add-value" data-parameter-add-value>＋ Add</button></div><input type="hidden" name="parameters[${index}][value]" data-parameter-values></div><div class="parameter-input-block parameter-unit-block"><label>Unit</label><input name="parameters[${index}][unit]" placeholder="e.g. mm / mtr" value="${escapeHtml(parameter.unit || '')}"></div><button type="button" class="icon-button danger parameter-remove" aria-label="Remove parameter">×</button>`;
    const chips = $('[data-parameter-value-chips]', row);
    const hidden = $('[data-parameter-values]', row);
    const entry = $('[data-parameter-value-entry]', row);
    const typeSelect = $('[data-parameter-input-type]', row);
    const valueBlock = $('[data-parameter-value-block]', row);
    const renderValues = () => {
        hidden.value = values.join(', ');
        chips.innerHTML = values.length ? '' : '<span class="parameter-values-empty">No values added</span>';
        values.forEach((value, valueIndex) => {
            const chip = document.createElement('span'); chip.className = 'parameter-value-chip';
            chip.innerHTML = `<b>${escapeHtml(value)}</b><button type="button" aria-label="Remove ${escapeHtml(value)}">×</button>`;
            $('button', chip).addEventListener('click', () => { values.splice(valueIndex, 1); renderValues(); });
            chips.appendChild(chip);
        });
    };
    const syncType = () => {
        const manual = typeSelect.value === 'manual';
        valueBlock.style.display = manual ? 'none' : '';
        if (manual) hidden.value = '';
        else renderValues();
    };
    const addValues = () => {
        if (typeSelect.value === 'manual') return;
        const incoming = entry.value.split(',').map((value) => value.trim()).filter(Boolean);
        incoming.forEach((value) => { if (!values.some((current) => current.toLowerCase() === value.toLowerCase())) values.push(value); });
        entry.value = ''; renderValues();
    };
    $('[data-parameter-add-value]', row).addEventListener('click', () => { addValues(); entry.focus(); });
    entry.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ',') { event.preventDefault(); addValues(); }
    });
    entry.addEventListener('blur', () => { if (entry.value.trim()) addValues(); });
    typeSelect.addEventListener('change', syncType);
    $('.parameter-remove', row).addEventListener('click', () => row.remove());
    row.flushParameterValue = addValues;
    list.appendChild(row); renderValues(); syncType();
}
$('[data-add-parameter]')?.addEventListener('click', () => addParameter());
if ($('[data-parameter-list]') && !$('[data-parameter-list]').children.length) addParameter({name:'Thickness',value:'',unit:'mm'});
$('[data-product-form]')?.addEventListener('submit', () => {
    $$('.multi-value-parameter', $('[data-product-form]')).forEach((row) => row.flushParameterValue?.());
});

function syncManualGrossField(form = $('[data-product-form]')) {
    const toggle = $('[data-manual-gross-toggle]', form);
    const field = $('[data-manual-gross-label-field]', form);
    if (!toggle || !field) return;
    field.style.display = toggle.checked ? '' : 'none';
    const input = $('input', field);
    if (input && toggle.checked && !input.value.trim()) input.value = 'Packing Weight';
}
$('[data-manual-gross-toggle]')?.addEventListener('change', () => syncManualGrossField());
syncManualGrossField();

$$('[data-edit-product]').forEach((button) => button.addEventListener('click', () => {
    const form = $('[data-product-form]'); const record = JSON.parse(button.dataset.record);
    setEditMode(form, record, button.dataset.action, 'Edit Baby Coil Product');
    syncManualGrossField(form);
    $('[data-parameter-list]').innerHTML = ''; (record.parameters || []).forEach(addParameter); if (!record.parameters?.length) addParameter(); openDrawer();
}));

function addVariant(value = '') {
    const list = $('[data-variant-list]'); if (!list) return;
    const row = document.createElement('div'); row.className = 'variant-row';
    row.innerHTML = `<input name="variants[]" required placeholder="Variant / type name" value="${escapeHtml(value)}"><button type="button" class="icon-button danger" aria-label="Remove variant">×</button>`;
    $('button', row).addEventListener('click', () => row.remove()); list.appendChild(row);
}
$('[data-add-variant]')?.addEventListener('click', () => addVariant());
if ($('[data-variant-list]') && !$('[data-variant-list]').children.length) addVariant();
$$('[data-edit-material]').forEach((button) => button.addEventListener('click', () => {
    const form = $('[data-material-form]'); const record = JSON.parse(button.dataset.record);
    setEditMode(form, record, button.dataset.action, 'Edit raw material');
    $('[data-variant-list]').innerHTML = ''; (record.variants || []).forEach(addVariant); openDrawer();
}));

$$('[data-edit-line]').forEach((button) => button.addEventListener('click', () => {
    const form = $('[data-line-form]'); const record = JSON.parse(button.dataset.record);
    setEditMode(form, record, button.dataset.action, 'Edit production line');
    const code = form.querySelector('input[name="code"]'); if (code) code.value = record.code || '';
    $$('input[name="mother_coil_products[]"]', form).forEach((input) => input.checked = record.mother_coil_products.map(Number).includes(Number(input.value)));
    $$('input[name="dross_types[]"]', form).forEach((input) => input.checked = record.dross_types.map(Number).includes(Number(input.value)));
    openDrawer();
}));

const stockItemsNode = $('#stock-items-json');
if (stockItemsNode) {
    const items = JSON.parse(stockItemsNode.textContent);
    $$('[data-stock-form]').forEach((form) => {
        const category = $('[data-stock-category]', form);
        const target = $('[data-stock-item]', form);
        if (!category || !target) return;
        const populate = () => {
            const rows = items[category.value] || [];
            target.innerHTML = '<option value="">Select item / type</option>' + rows.map((row) => `<option value="${row.id}">${escapeHtml(row.name)}</option>`).join('');
        };
        category.addEventListener('change', populate);
        populate();
    });
}

$('[data-danger-clear-form]')?.addEventListener('submit', (event) => {
    if (!confirm('This will delete all inventory ledger rows and reset coil ID reservations. Continue?')) event.preventDefault();
});

function escapeHtml(value) {
    const div = document.createElement('div'); div.textContent = String(value ?? ''); return div.innerHTML;
}

if (document.body.dataset.reopen === '1' || document.body.dataset.hasErrors === '1') openDrawer();

$$('[data-activity-filter]').forEach((button) => button.addEventListener('click', () => {
    const filter = button.dataset.activityFilter;
    $$('[data-activity-filter]').forEach((item) => item.classList.toggle('active', item === button));
    $$('[data-movement-kind]').forEach((row) => row.classList.toggle('is-hidden', filter !== 'all' && row.dataset.movementKind !== filter));
}));

if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    $$('[data-counter]').forEach((counter) => {
        const target = Number(counter.dataset.counter || 0);
        const unit = counter.querySelector('small')?.outerHTML || '';
        const started = performance.now();
        const animate = (now) => {
            const progress = Math.min(1, (now - started) / 700);
            const eased = 1 - Math.pow(1 - progress, 3);
            counter.innerHTML = `${(target * eased).toLocaleString('en-IN', { minimumFractionDigits: 3, maximumFractionDigits: 3 })} ${unit}`;
            if (progress < 1) requestAnimationFrame(animate);
        };
        requestAnimationFrame(animate);
    });
}

const labelDesignerForm = $('#label-designer-form');
if (labelDesignerForm) {
    const canvas = $('[data-label-canvas]', labelDesignerForm);
    const canvasEmpty = $('[data-label-empty]', labelDesignerForm);
    const elementsInput = $('[data-label-elements]', labelDesignerForm);
    const methodSlot = $('[data-label-method]', labelDesignerForm);
    const formTitle = $('[data-label-form-title]', labelDesignerForm);
    const saveButton = $('[data-save-label]', labelDesignerForm);
    const saveStatus = $('[data-save-status]', labelDesignerForm);
    const properties = $('[data-element-properties]', labelDesignerForm);
    const selectionEmpty = $('[data-selection-empty]', labelDesignerForm);
    const sizeSelect = $('[data-label-size]', labelDesignerForm);
    const dimensions = $('[data-canvas-dimensions]', labelDesignerForm);
    const borderStyle = $('[data-border-style]', labelDesignerForm);
    const borderWidth = $('[data-border-width]', labelDesignerForm);
    const borderWidthOutput = $('[data-border-width-output]', labelDesignerForm);
    const borderColor = $('[data-border-color]', labelDesignerForm);
    const backgroundColor = $('[data-background-color]', labelDesignerForm);
    const elementName = $('[data-element-name]', labelDesignerForm);
    const elementValue = $('[data-element-value]', labelDesignerForm);
    const elementFontSize = $('[data-element-font-size]', labelDesignerForm);
    const fontSizeOutput = $('[data-font-size-output]', labelDesignerForm);
    const elementWidth = $('[data-element-width]', labelDesignerForm);
    const elementWidthOutput = $('[data-element-width-output]', labelDesignerForm);
    const elementWeight = $('[data-element-weight]', labelDesignerForm);
    const elementAlign = $('[data-element-align]', labelDesignerForm);
    const nameInput = $('[name="name"]', labelDesignerForm);
    const attributeConfig = {};
    let selectedId = null;
    let draggedAttribute = null;
    let labelElements = [];

    $$('[data-label-attribute]', labelDesignerForm).forEach((button) => {
        attributeConfig[button.dataset.labelAttribute] = {
            name: button.dataset.attributeName,
            value: button.dataset.attributeValue,
        };
    });

    const clamp = (value, minimum, maximum) => Math.min(maximum, Math.max(minimum, value));
    const selectedElement = () => labelElements.find((element) => element.id === selectedId);
    const newElementId = () => `label-${Date.now()}-${Math.random().toString(16).slice(2)}`;
    const markDirty = () => { saveStatus.textContent = 'Unsaved changes'; };

    function canvasSize() {
        const [width, height] = sizeSelect.value.split('x').map(Number);
        return {width, height};
    }

    function syncCanvasAppearance() {
        const {width, height} = canvasSize();
        const ratio = width / height;
        canvas.style.width = `${Math.min(520, Math.max(250, 480 * ratio))}px`;
        canvas.style.aspectRatio = `${width} / ${height}`;
        canvas.style.borderStyle = borderStyle.value;
        canvas.style.borderWidth = borderStyle.value === 'none' ? '0px' : `${borderWidth.value}px`;
        canvas.style.borderColor = borderColor.value;
        canvas.style.backgroundColor = backgroundColor.value;
        dimensions.textContent = `${width} × ${height} mm`;
        borderWidthOutput.textContent = `${borderWidth.value} px`;
    }

    function normalizeElement(element) {
        const width = clamp(Number(element.width ?? 50), 10, 100);
        const config = attributeConfig[element.type] || {name: 'Label', value: 'Custom text'};
        const attributeName = String(element.attribute_name ?? config.name).slice(0, 50);
        let attributeValue = String(element.value ?? element.text ?? config.value).slice(0, 120);
        if (attributeName && attributeValue.startsWith(`${attributeName}: `)) {
            attributeValue = attributeValue.slice(attributeName.length + 2);
        }
        const normalized = {
            id: String(element.id || newElementId()),
            type: String(element.type || 'custom_text'),
            attribute_name: attributeName,
            value: attributeValue,
            x: clamp(Number(element.x ?? 5), 0, 100 - width),
            y: clamp(Number(element.y ?? 5), 0, 92),
            width,
            font_size: clamp(Number(element.font_size ?? 14), 8, 48),
            font_weight: [400, 600, 700, 800].includes(Number(element.font_weight)) ? Number(element.font_weight) : 600,
            text_align: ['left', 'center', 'right'].includes(element.text_align) ? element.text_align : 'left',
        };
        normalized.text = (normalized.value ? `${normalized.attribute_name} ${normalized.value}` : normalized.attribute_name).trim().slice(0, 180);
        return normalized;
    }

    function addElement(type, x = 8, y = 8) {
        const defaults = {
            product_name: {width: 72, font_size: 18, font_weight: 800},
            barcode: {width: 48, font_size: 12, font_weight: 600, text_align: 'center'},
            custom_text: {width: 60, font_size: 14},
        };
        const element = normalizeElement({
            id: newElementId(),
            type,
            attribute_name: attributeConfig[type]?.name || 'Label',
            value: attributeConfig[type]?.value ?? 'Custom text',
            x,
            y,
            width: defaults[type]?.width || 55,
            font_size: defaults[type]?.font_size || 13,
            font_weight: defaults[type]?.font_weight || 600,
            text_align: defaults[type]?.text_align || 'left',
        });
        labelElements.push(element);
        selectedId = element.id;
        renderCanvas();
        markDirty();
    }

    function applyElementStyle(node, element) {
        node.style.left = `${element.x}%`;
        node.style.top = `${element.y}%`;
        node.style.width = `${element.width}%`;
        node.style.fontSize = `${element.font_size}px`;
        node.style.fontWeight = element.font_weight;
        node.style.textAlign = element.text_align;
        node.style.justifyContent = element.text_align === 'center' ? 'center' : (element.text_align === 'right' ? 'flex-end' : 'flex-start');
    }

    function renderCanvas() {
        canvas.innerHTML = '';
        labelElements.forEach((element) => {
            const node = document.createElement('div');
            node.className = `label-element${element.id === selectedId ? ' selected' : ''}${element.type === 'barcode' ? ' is-barcode' : ''}`;
            node.dataset.elementId = element.id;
            node.textContent = element.type === 'barcode' ? '' : element.text;
            if (element.type === 'barcode') node.setAttribute('aria-label', `Barcode ${element.value}`);
            applyElementStyle(node, element);
            node.addEventListener('click', (event) => {
                event.stopPropagation();
                selectedId = element.id;
                renderCanvas();
            });
            node.addEventListener('pointerdown', (event) => beginElementDrag(event, node, element));
            canvas.appendChild(node);
        });
        canvasEmpty.classList.toggle('show', labelElements.length === 0);
        syncInspector();
    }

    function beginElementDrag(event, node, element) {
        if (event.button !== 0) return;
        event.preventDefault();
        selectedId = element.id;
        const rectangle = canvas.getBoundingClientRect();
        const startX = event.clientX;
        const startY = event.clientY;
        const originalX = element.x;
        const originalY = element.y;
        node.classList.add('dragging', 'selected');

        const move = (moveEvent) => {
            const deltaX = ((moveEvent.clientX - startX) / rectangle.width) * 100;
            const deltaY = ((moveEvent.clientY - startY) / rectangle.height) * 100;
            element.x = clamp(originalX + deltaX, 0, 100 - element.width);
            element.y = clamp(originalY + deltaY, 0, 92);
            applyElementStyle(node, element);
            markDirty();
        };
        const finish = () => {
            document.removeEventListener('pointermove', move);
            document.removeEventListener('pointerup', finish);
            renderCanvas();
        };
        document.addEventListener('pointermove', move);
        document.addEventListener('pointerup', finish, {once: true});
    }

    function syncInspector() {
        const element = selectedElement();
        properties.hidden = !element;
        selectionEmpty.hidden = Boolean(element);
        if (!element) return;
        elementName.value = element.attribute_name;
        elementValue.value = element.value;
        elementFontSize.value = element.font_size;
        fontSizeOutput.textContent = `${element.font_size} px`;
        elementWidth.value = element.width;
        elementWidthOutput.textContent = `${Math.round(element.width)}%`;
        elementWeight.value = String(element.font_weight);
        elementAlign.value = element.text_align;
    }

    function updateSelectedNode() {
        const element = selectedElement();
        const node = element ? canvas.querySelector(`[data-element-id="${CSS.escape(element.id)}"]`) : null;
        if (!element || !node) return;
        element.text = (element.value ? `${element.attribute_name} ${element.value}` : element.attribute_name).trim().slice(0, 180);
        node.textContent = element.type === 'barcode' ? '' : element.text;
        if (element.type === 'barcode') node.setAttribute('aria-label', `Barcode ${element.value}`);
        applyElementStyle(node, element);
    }

    function resetDesigner() {
        labelDesignerForm.action = labelDesignerForm.dataset.createAction;
        methodSlot.innerHTML = '';
        formTitle.textContent = 'Create label design';
        saveButton.textContent = 'Save label design';
        nameInput.value = '';
        sizeSelect.value = '100x100';
        borderStyle.value = 'solid';
        borderWidth.value = '1';
        borderColor.value = '#172033';
        backgroundColor.value = '#ffffff';
        labelElements = [];
        selectedId = null;
        syncCanvasAppearance();
        renderCanvas();
        saveStatus.textContent = 'Changes are ready to save';
    }

    $$('[data-label-attribute]', labelDesignerForm).forEach((button) => {
        button.addEventListener('click', () => addElement(button.dataset.labelAttribute, 8 + (labelElements.length % 4) * 5, 8 + (labelElements.length % 6) * 11));
        button.addEventListener('dragstart', (event) => {
            draggedAttribute = button.dataset.labelAttribute;
            event.dataTransfer.effectAllowed = 'copy';
            event.dataTransfer.setData('text/plain', draggedAttribute);
        });
        button.addEventListener('dragend', () => { draggedAttribute = null; canvas.classList.remove('is-drop-target'); });
    });

    canvas.addEventListener('dragover', (event) => {
        if (!draggedAttribute) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
        canvas.classList.add('is-drop-target');
    });
    canvas.addEventListener('dragleave', () => canvas.classList.remove('is-drop-target'));
    canvas.addEventListener('drop', (event) => {
        event.preventDefault();
        canvas.classList.remove('is-drop-target');
        const type = draggedAttribute || event.dataTransfer.getData('text/plain');
        if (!attributeConfig[type]) return;
        const rectangle = canvas.getBoundingClientRect();
        addElement(type, ((event.clientX - rectangle.left) / rectangle.width) * 100 - 5, ((event.clientY - rectangle.top) / rectangle.height) * 100 - 3);
        draggedAttribute = null;
    });
    canvas.addEventListener('click', () => { selectedId = null; renderCanvas(); });

    elementName.addEventListener('input', () => {
        const element = selectedElement(); if (!element) return;
        element.attribute_name = elementName.value.slice(0, 50);
        updateSelectedNode(); markDirty();
    });
    elementValue.addEventListener('input', () => {
        const element = selectedElement(); if (!element) return;
        element.value = elementValue.value.slice(0, 120);
        updateSelectedNode(); markDirty();
    });
    elementFontSize.addEventListener('input', () => {
        const element = selectedElement(); if (!element) return;
        element.font_size = Number(elementFontSize.value);
        fontSizeOutput.textContent = `${element.font_size} px`;
        updateSelectedNode(); markDirty();
    });
    elementWidth.addEventListener('input', () => {
        const element = selectedElement(); if (!element) return;
        element.width = Number(elementWidth.value);
        element.x = clamp(element.x, 0, 100 - element.width);
        elementWidthOutput.textContent = `${element.width}%`;
        updateSelectedNode(); markDirty();
    });
    elementWeight.addEventListener('change', () => {
        const element = selectedElement(); if (!element) return;
        element.font_weight = Number(elementWeight.value);
        updateSelectedNode(); markDirty();
    });
    elementAlign.addEventListener('change', () => {
        const element = selectedElement(); if (!element) return;
        element.text_align = elementAlign.value;
        updateSelectedNode(); markDirty();
    });
    $('[data-remove-element]', labelDesignerForm).addEventListener('click', () => {
        labelElements = labelElements.filter((element) => element.id !== selectedId);
        selectedId = null; renderCanvas(); markDirty();
    });

    [sizeSelect, borderStyle, borderWidth, borderColor, backgroundColor].forEach((control) => control.addEventListener('input', () => {
        syncCanvasAppearance(); markDirty();
    }));
    nameInput.addEventListener('input', markDirty);
    $('[data-clear-label]', labelDesignerForm).addEventListener('click', () => {
        if (labelElements.length && !confirm('Clear all attributes from this label?')) return;
        labelElements = []; selectedId = null; renderCanvas(); markDirty();
    });
    $('[data-new-label]', labelDesignerForm).addEventListener('click', resetDesigner);

    $$('[data-edit-label]').forEach((button) => button.addEventListener('click', () => {
        const record = JSON.parse(button.dataset.labelRecord);
        labelDesignerForm.action = record.update_url;
        methodSlot.innerHTML = '<input type="hidden" name="_method" value="PUT">';
        formTitle.textContent = `Edit ${record.name}`;
        saveButton.textContent = 'Update label design';
        nameInput.value = record.name;
        sizeSelect.value = record.label_size;
        borderStyle.value = record.border_style;
        borderWidth.value = record.border_width;
        borderColor.value = record.border_color;
        backgroundColor.value = record.background_color;
        labelElements = (record.elements || []).map(normalizeElement);
        selectedId = labelElements[0]?.id || null;
        syncCanvasAppearance();
        renderCanvas();
        saveStatus.textContent = 'Editing saved design';
        labelDesignerForm.scrollIntoView({behavior: 'smooth', block: 'start'});
    }));

    labelDesignerForm.addEventListener('submit', (event) => {
        if (!labelElements.length) {
            event.preventDefault();
            alert('Add at least one attribute to the label before saving.');
            return;
        }
        elementsInput.value = JSON.stringify(labelElements);
        saveStatus.textContent = 'Saving design…';
        saveButton.disabled = true;
    });

    try {
        const initialElements = JSON.parse(labelDesignerForm.dataset.initialElements || '[]');
        labelElements = Array.isArray(initialElements) ? initialElements.map(normalizeElement) : [];
    } catch {
        labelElements = [];
    }
    if (!labelElements.length && !elementsInput.value) {
        labelElements = [normalizeElement({type: 'product_name', attribute_name: attributeConfig.product_name.name, value: attributeConfig.product_name.value, x: 14, y: 18, width: 72, font_size: 18, font_weight: 800, text_align: 'center'})];
    }
    selectedId = labelElements[0]?.id || null;
    syncCanvasAppearance();
    renderCanvas();
}

const masterSearchInput = $('[data-master-search-input]');

function initializeLocalizedDatePickers() {
    $$('input[type="date"]').forEach((nativeInput) => {
        if (nativeInput.dataset.localizedDate === '1') return;
        nativeInput.dataset.localizedDate = '1';

        const wrapper = document.createElement('div');
        wrapper.className = 'localized-date-picker';
        const displayInput = document.createElement('input');
        displayInput.type = 'text';
        displayInput.className = 'localized-date-display';
        displayInput.placeholder = 'DD/MM/YYYY';
        displayInput.inputMode = 'numeric';
        displayInput.autocomplete = 'off';
        displayInput.required = nativeInput.required;
        displayInput.setAttribute('aria-label', nativeInput.getAttribute('aria-label') || 'Date in DD/MM/YYYY format');
        nativeInput.required = false;

        const calendarButton = document.createElement('button');
        calendarButton.type = 'button';
        calendarButton.className = 'localized-date-button';
        calendarButton.setAttribute('aria-label', 'Open calendar');
        calendarButton.innerHTML = '<span aria-hidden="true">▦</span>';

        nativeInput.parentNode.insertBefore(wrapper, nativeInput);
        wrapper.append(displayInput, calendarButton, nativeInput);
        nativeInput.classList.add('localized-date-native');
        nativeInput.tabIndex = -1;

        const displayDate = (isoDate) => {
            if (!isoDate) return '';
            const [year, month, day] = isoDate.split('-');
            return day && month && year ? `${day}/${month}/${year}` : '';
        };
        const syncDisplay = () => {
            displayInput.value = displayDate(nativeInput.value);
            displayInput.setCustomValidity('');
        };
        const syncNative = () => {
            const value = displayInput.value.trim();
            if (!value) {
                nativeInput.value = '';
                displayInput.setCustomValidity(displayInput.required ? 'Please select a date.' : '');
                return !displayInput.required;
            }
            const match = value.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
            if (!match) {
                displayInput.setCustomValidity('Enter the date as DD/MM/YYYY.');
                return false;
            }
            const [, day, month, year] = match;
            const date = new Date(Number(year), Number(month) - 1, Number(day));
            const valid = date.getFullYear() === Number(year) && date.getMonth() === Number(month) - 1 && date.getDate() === Number(day);
            if (!valid) {
                displayInput.setCustomValidity('Enter a valid date.');
                return false;
            }
            const isoDate = `${year}-${month}-${day}`;
            if ((nativeInput.min && isoDate < nativeInput.min) || (nativeInput.max && isoDate > nativeInput.max)) {
                displayInput.setCustomValidity('Select a date within the allowed range.');
                return false;
            }
            nativeInput.value = isoDate;
            displayInput.setCustomValidity('');
            return true;
        };

        displayInput.addEventListener('input', () => {
            const digits = displayInput.value.replace(/\D/g, '').slice(0, 8);
            displayInput.value = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4, 8)].filter(Boolean).join('/');
            if (digits.length === 8) syncNative();
            else displayInput.setCustomValidity('');
        });
        displayInput.addEventListener('blur', syncNative);
        nativeInput.addEventListener('change', syncDisplay);
        calendarButton.addEventListener('click', () => {
            if (typeof nativeInput.showPicker === 'function') nativeInput.showPicker();
            else nativeInput.click();
        });
        displayInput.form?.addEventListener('submit', (event) => {
            if (!syncNative()) {
                event.preventDefault();
                displayInput.reportValidity();
            }
        });
        syncDisplay();
    });
}

initializeLocalizedDatePickers();

document.addEventListener('keydown', (event) => {
    if (!masterSearchInput || event.key !== '/' || ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return;
    event.preventDefault();
    masterSearchInput.focus();
});

const filterToggle = $('[data-filter-toggle]');
const filterPanel = $('[data-filter-panel]');
filterToggle?.addEventListener('click', () => {
    const collapsed = filterPanel?.classList.toggle('is-collapsed');
    filterToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    const icon = $('i', filterToggle);
    if (icon) icon.textContent = collapsed ? '⌄' : '⌃';
});

$$('[data-transaction-toggle]').forEach((button) => button.addEventListener('click', () => {
    const section = button.closest('[data-transaction-section]');
    const collapsed = section?.classList.toggle('is-collapsed');
    button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    const label = $('span', button);
    if (label) label.textContent = collapsed ? 'Show entries' : 'Hide entries';
}));
