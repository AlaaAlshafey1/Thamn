@extends('layouts.master')
@section('title', 'تعديل خطوة')

@section('content')
    <div class="card p-4">
        <h3 class="mb-4">تعديل خطوة</h3>

        <form action="{{ route('home_steps.update', $homeStep->id) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">العنوان (عربي) *</label>
                    <input type="text" name="title_ar" class="form-control @error('title_ar') is-invalid @enderror"
                        value="{{ old('title_ar', $homeStep->title_ar) }}" required>
                    @error('title_ar')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Title (English) *</label>
                    <input type="text" name="title_en" class="form-control @error('title_en') is-invalid @enderror"
                        value="{{ old('title_en', $homeStep->title_en) }}" required>
                    @error('title_en')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">العنوان الفرعي (عربي)</label>
                    <input type="text" name="sub_title_ar" class="form-control @error('sub_title_ar') is-invalid @enderror"
                        value="{{ old('sub_title_ar', $homeStep->sub_title_ar) }}">
                    @error('sub_title_ar')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Subtitle (English)</label>
                    <input type="text" name="sub_title_en" class="form-control @error('sub_title_en') is-invalid @enderror"
                        value="{{ old('sub_title_en', $homeStep->sub_title_en) }}">
                    @error('sub_title_en')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">الوصف (عربي)</label>
                    <textarea name="desc_ar" class="form-control @error('desc_ar') is-invalid @enderror"
                        rows="3">{{ old('desc_ar', $homeStep->desc_ar) }}</textarea>
                    @error('desc_ar')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Description (English)</label>
                    <textarea name="desc_en" class="form-control @error('desc_en') is-invalid @enderror"
                        rows="3">{{ old('desc_en', $homeStep->desc_en) }}</textarea>
                    @error('desc_en')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label">النوع *</label>
                    <select name="type" class="form-control @error('type') is-invalid @enderror" required>
                        <option value="steps" {{ old('type', $homeStep->type) == 'steps' ? 'selected' : '' }}>خطوات (Steps)
                        </option>
                        <option value="check" {{ old('type', $homeStep->type) == 'check' ? 'selected' : '' }}>قائمة تحقق
                            (Checklist)</option>
                        <option value="image" {{ old('type', $homeStep->type) == 'image' ? 'selected' : '' }}>صور (Images)
                        </option>
                        <option value="banner" {{ old('type', $homeStep->type) == 'banner' ? 'selected' : '' }}>بنر (banner)
                        </option>
                    </select>
                    @error('type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4 mb-3">
                    <label class="form-label">الترتيب</label>
                    <input type="number" name="sort_order" class="form-control @error('sort_order') is-invalid @enderror"
                        value="{{ old('sort_order', $homeStep->sort_order) }}">
                    @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-md-4 mb-3">
                    <label class="form-label">الحالة</label>
                    <div class="form-check form-switch mt-2">
                        <input type="checkbox" name="is_active" class="form-check-input" id="is_active" {{ old('is_active', $homeStep->is_active) ? 'checked' : '' }}>
                        <label class="form-check-label" for="is_active">نشط</label>
                    </div>
                </div>
            </div>

            <hr>

            <hr>

            <h5 class="mb-3">العناصر (Items)</h5>
            <div id="items-container">
                @foreach($homeStep->items as $index => $item)
                    <div class="item-row mb-3 p-3 border rounded">
                        <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                            <span class="badge bg-warning text-dark item-order-badge" style="font-size: 0.85rem; padding: 6px 12px;">
                                شريحة #<span class="order-num">{{ $index + 1 }}</span>
                            </span>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary move-up-item" title="تحريك لأعلى" {{ $loop->first ? 'disabled' : '' }}>
                                    <i class="bx bx-up-arrow-alt"></i> لأعلى
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary move-down-item" title="تحريك لأسفل" {{ $loop->last ? 'disabled' : '' }}>
                                    <i class="bx bx-down-arrow-alt"></i> لأسفل
                                </button>
                            </div>
                        </div>
                        <input type="hidden" name="items[{{ $index }}][existing_image]" class="item-existing-image" value="{{ $item['image'] ?? '' }}">
                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <label class="form-label label-text">العنوان (عربي) *</label>
                                <input type="text" name="items[{{ $index }}][label_ar]" class="form-control item-label"
                                    value="{{ $item['label_ar'] ?? '' }}" {{ $homeStep->type == 'banner' ? '' : 'required' }}>
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label label-text-en">العنوان (إنجليزي) *</label>
                                <input type="text" name="items[{{ $index }}][label_en]" class="form-control item-label-en"
                                    value="{{ $item['label_en'] ?? '' }}" {{ $homeStep->type == 'banner' ? '' : 'required' }}>
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label value-text">الوصف (عربي) *</label>
                                <input type="text" name="items[{{ $index }}][value_ar]" class="form-control item-value"
                                    value="{{ $item['value_ar'] ?? '' }}" {{ $homeStep->type == 'banner' ? '' : 'required' }}>
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label value-text-en">الوصف (إنجليزي) *</label>
                                <input type="text" name="items[{{ $index }}][value_en]" class="form-control item-value-en"
                                    value="{{ $item['value_en'] ?? '' }}" {{ $homeStep->type == 'banner' ? '' : 'required' }}>
                            </div>
                            <div class="col-md-10 image-field mt-2"
                                style="display: {{ in_array($homeStep->type, ['image', 'banner']) ? 'block' : 'none' }};">
                                <label class="form-label">الصورة / ملف الموشن (Image / GIF / Video)</label>
                                <input type="file" name="items[{{ $index }}][image]" class="form-control image-input" accept="image/*,video/mp4,video/webm,video/quicktime,.json" {{ $homeStep->type == 'banner' ? 'multiple' : '' }}>
                                @if(!empty($item['image']))
                                    @php
                                        $rawMedia = (string) $item['image'];
                                        if (preg_match('#storage/(.+)$#', $rawMedia, $sm)) {
                                            $mediaUrl = asset('storage/' . ltrim($sm[1], '/'));
                                        } elseif (!filter_var($rawMedia, FILTER_VALIDATE_URL)) {
                                            $mediaUrl = asset('storage/' . ltrim($rawMedia, '/'));
                                        } else {
                                            $mediaUrl = $rawMedia;
                                        }
                                        $mediaExt = strtolower(pathinfo((string) parse_url($mediaUrl, PHP_URL_PATH), PATHINFO_EXTENSION));
                                        $isVideo  = in_array($mediaExt, ['mp4', 'webm', 'mov', 'ogg'], true);
                                        $isJson   = $mediaExt === 'json';
                                    @endphp
                                    <div class="mt-2 d-flex align-items-center gap-2 flex-wrap">
                                        @if($isVideo)
                                            <video src="{{ $mediaUrl }}" autoplay loop muted playsinline controls style="height: 80px; max-width: 180px; border-radius: 8px; border: 1px solid rgba(148,163,184,0.3); background: #000;"></video>
                                        @elseif($isJson)
                                            <span class="badge bg-info text-white px-3 py-2"><i class="bx bx-movie-play"></i> ملف موشن Lottie (JSON)</span>
                                        @else
                                            <img src="{{ $mediaUrl }}" class="img-thumbnail" style="height: 64px; max-width: 160px; object-fit: contain;" alt="Media Preview">
                                        @endif
                                        <small class="text-muted"><a href="{{ $mediaUrl }}" target="_blank" class="btn btn-sm btn-outline-info">عرض الملف</a></small>
                                    </div>
                                @endif
                            </div>
                            <div class="col-md-2 d-flex align-items-end mt-2">
                                <button type="button" class="btn btn-danger btn-sm remove-item" {{ count($homeStep->items) == 1 ? 'disabled' : '' }}>حذف</button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <button type="button" class="btn btn-success mb-3" id="add-item">إضافة عنصر +</button>

            <hr>

            <div class="text-end">
                <a href="{{ route('home_steps.index') }}" class="btn btn-secondary">إلغاء</a>
                <button type="submit" class="btn btn-primary">تحديث</button>
            </div>
        </form>
    </div>

    <script>
        let itemIndex = {{ count($homeStep->items) }};

        // Toggle image fields based on type selection
        function toggleImageFields() {
            const type = document.querySelector('select[name="type"]').value;
            const imageFields = document.querySelectorAll('.image-field');
            const bannerUpload = document.getElementById('banner-multiple-upload');
            const itemLabels = document.querySelectorAll('.item-label, .item-label-en');
            const itemValues = document.querySelectorAll('.item-value, .item-value-en');
            const labelTexts = document.querySelectorAll('.label-text, .label-text-en');
            const valueTexts = document.querySelectorAll('.value-text, .value-text-en');

            if (type === 'image' || type === 'banner') {
                imageFields.forEach(field => field.style.display = 'block');
            } else {
                imageFields.forEach(field => field.style.display = 'none');
            }

            if (type === 'banner') {
                if(bannerUpload) bannerUpload.style.display = 'block';
                itemLabels.forEach(el => el.required = false);
                itemValues.forEach(el => el.required = false);
                labelTexts.forEach(el => el.innerText = 'العنوان (اختياري)');
                valueTexts.forEach(el => el.innerText = 'الوصف (اختياري)');
            } else {
                if(bannerUpload) bannerUpload.style.display = 'none';
                itemLabels.forEach(el => el.required = true);
                itemValues.forEach(el => el.required = true);
                document.querySelectorAll('.label-text').forEach(el => el.innerText = 'العنوان (عربي) *');
                document.querySelectorAll('.label-text-en').forEach(el => el.innerText = 'العنوان (إنجليزي) *');
                document.querySelectorAll('.value-text').forEach(el => el.innerText = 'الوصف (عربي) *');
                document.querySelectorAll('.value-text-en').forEach(el => el.innerText = 'الوصف (إنجليزي) *');
            }
        }

        // Initialize on page load
        toggleImageFields();

        // Listen for type changes
        document.querySelector('select[name="type"]').addEventListener('change', toggleImageFields);

        document.getElementById('add-item').addEventListener('click', function () {
            const container = document.getElementById('items-container');
            const type = document.querySelector('select[name="type"]').value;
            const imageFieldDisplay = (type === 'image' || type === 'banner') ? 'block' : 'none';
            const isRequired = type !== 'banner' ? 'required' : '';
            const labelTextAr = type === 'banner' ? 'العنوان (اختياري)' : 'العنوان (عربي) *';
            const labelTextEn = type === 'banner' ? 'العنوان (اختياري)' : 'العنوان (إنجليزي) *';
            const valueTextAr = type === 'banner' ? 'الوصف (اختياري)' : 'الوصف (عربي) *';
            const valueTextEn = type === 'banner' ? 'الوصف (اختياري)' : 'الوصف (إنجليزي) *';

            const newItem = `
                        <div class="item-row mb-3 p-3 border rounded">
                            <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                                <span class="badge bg-warning text-dark item-order-badge" style="font-size: 0.85rem; padding: 6px 12px;">
                                    شريحة #<span class="order-num">${itemIndex + 1}</span>
                                </span>
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary move-up-item" title="تحريك لأعلى">
                                        <i class="bx bx-up-arrow-alt"></i> لأعلى
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary move-down-item" title="تحريك لأسفل">
                                        <i class="bx bx-down-arrow-alt"></i> لأسفل
                                    </button>
                                </div>
                            </div>
                            <input type="hidden" name="items[${itemIndex}][existing_image]" class="item-existing-image" value="">
                            <div class="row">
                                <div class="col-md-6 mb-2">
                                    <label class="form-label label-text">${labelTextAr}</label>
                                    <input type="text" name="items[${itemIndex}][label_ar]" class="form-control item-label" ${isRequired}>
                                </div>
                                <div class="col-md-6 mb-2">
                                    <label class="form-label label-text-en">${labelTextEn}</label>
                                    <input type="text" name="items[${itemIndex}][label_en]" class="form-control item-label-en" ${isRequired}>
                                </div>
                                <div class="col-md-6 mb-2">
                                    <label class="form-label value-text">${valueTextAr}</label>
                                    <input type="text" name="items[${itemIndex}][value_ar]" class="form-control item-value" ${isRequired}>
                                </div>
                                <div class="col-md-6 mb-2">
                                    <label class="form-label value-text-en">${valueTextEn}</label>
                                    <input type="text" name="items[${itemIndex}][value_en]" class="form-control item-value-en" ${isRequired}>
                                </div>
                                <div class="col-md-10 image-field mt-2" style="display: ${imageFieldDisplay};">
                                    <label class="form-label">الصورة / ملف الموشن (Image / GIF / Video)</label>
                                    <input type="file" name="items[${itemIndex}][image]" class="form-control image-input" accept="image/*,video/mp4,video/webm,video/quicktime,.json" ${type === 'banner' ? 'multiple' : ''}>
                                </div>
                                <div class="col-md-2 d-flex align-items-end mt-2">
                                    <button type="button" class="btn btn-danger btn-sm remove-item">حذف</button>
                                </div>
                            </div>
                        </div>
                    `;
            container.insertAdjacentHTML('beforeend', newItem);
            const lastItem = container.lastElementChild;
            const lastInput = lastItem.querySelector('.image-input');
            if (lastInput) {
                lastInput.addEventListener('change', handleImageChange);
            }
            itemIndex++;
            updateRemoveButtons();
        });

        function handleImageChange(e) {
            const type = document.querySelector('select[name="type"]').value;
            if (type !== 'banner') return;

            const files = e.target.files;
            if (files.length > 1) {
                const container = document.getElementById('items-container');
                const labelAr = e.target.closest('.item-row').querySelector('.item-label').value;
                const labelEn = e.target.closest('.item-row').querySelector('.item-label-en').value;
                const valueAr = e.target.closest('.item-row').querySelector('.item-value').value;
                const valueEn = e.target.closest('.item-row').querySelector('.item-value-en').value;

                // Create a DataTransfer for the current input (keep only the first file)
                const dtFirst = new DataTransfer();
                dtFirst.items.add(files[0]);
                e.target.files = dtFirst.files;

                // For the rest of the files, create new rows
                for (let i = 1; i < files.length; i++) {
                    const newItemHTML = `
                        <div class="item-row mb-3 p-3 border rounded">
                            <div class="row">
                                <div class="col-md-6 mb-2">
                                    <label class="form-label label-text">العنوان (اختياري)</label>
                                    <input type="text" name="items[${itemIndex}][label_ar]" class="form-control item-label" value="${labelAr}">
                                </div>
                                <div class="col-md-6 mb-2">
                                    <label class="form-label label-text-en">العنوان (اختياري)</label>
                                    <input type="text" name="items[${itemIndex}][label_en]" class="form-control item-label-en" value="${labelEn}">
                                </div>
                                <div class="col-md-6 mb-2">
                                    <label class="form-label value-text">الوصف (اختياري)</label>
                                    <input type="text" name="items[${itemIndex}][value_ar]" class="form-control item-value" value="${valueAr}">
                                </div>
                                <div class="col-md-6 mb-2">
                                    <label class="form-label value-text-en">الوصف (اختياري)</label>
                                    <input type="text" name="items[${itemIndex}][value_en]" class="form-control item-value-en" value="${valueEn}">
                                </div>
                                <div class="col-md-10 image-field mt-2" style="display: block;">
                                    <label class="form-label">الصورة (Image)</label>
                                    <input type="file" name="items[${itemIndex}][image]" class="form-control image-input" accept="image/*" multiple>
                                </div>
                                <div class="col-md-2 d-flex align-items-end mt-2">
                                    <button type="button" class="btn btn-danger btn-sm remove-item">حذف</button>
                                </div>
                            </div>
                        </div>
                    `;
                    container.insertAdjacentHTML('beforeend', newItemHTML);
                    const lastRow = container.lastElementChild;
                    const lastInput = lastRow.querySelector('.image-input');

                    // Assign the file to the new input using DataTransfer
                    const dt = new DataTransfer();
                    dt.items.add(files[i]);
                    lastInput.files = dt.files;

                    lastInput.addEventListener('change', handleImageChange);
                    itemIndex++;
                }
                updateRemoveButtons();
            }
        }

        // Add listener to initial inputs
        document.querySelectorAll('.image-input').forEach(input => {
            input.addEventListener('change', handleImageChange);
        });

        document.getElementById('items-container').addEventListener('click', function (e) {
            const removeBtn = e.target.closest('.remove-item');
            if (removeBtn) {
                removeBtn.closest('.item-row').remove();
                reindexItems();
                return;
            }

            const upBtn = e.target.closest('.move-up-item');
            if (upBtn) {
                const row = upBtn.closest('.item-row');
                const prev = row.previousElementSibling;
                if (prev) {
                    row.parentNode.insertBefore(row, prev);
                    reindexItems();
                }
                return;
            }

            const downBtn = e.target.closest('.move-down-item');
            if (downBtn) {
                const row = downBtn.closest('.item-row');
                const next = row.nextElementSibling;
                if (next) {
                    row.parentNode.insertBefore(next, row);
                    reindexItems();
                }
            }
        });

        function reindexItems() {
            const items = document.querySelectorAll('#items-container .item-row');
            items.forEach((item, index) => {
                const numSpan = item.querySelector('.order-num');
                if (numSpan) numSpan.textContent = index + 1;

                item.querySelectorAll('input[name^="items["], textarea[name^="items["], select[name^="items["]').forEach(el => {
                    el.name = el.name.replace(/^items\[\d+\]/, `items[${index}]`);
                });

                const removeBtn = item.querySelector('.remove-item');
                if (removeBtn) removeBtn.disabled = (items.length === 1);

                const upBtn = item.querySelector('.move-up-item');
                if (upBtn) upBtn.disabled = (index === 0);

                const downBtn = item.querySelector('.move-down-item');
                if (downBtn) downBtn.disabled = (index === items.length - 1);
            });
            itemIndex = items.length;
        }

        function updateRemoveButtons() {
            reindexItems();
        }

        reindexItems();
    </script>
@endsection
