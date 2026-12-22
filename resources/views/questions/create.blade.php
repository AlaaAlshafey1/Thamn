@extends('layouts.master')
@section('title', 'إضافة سؤال جديد')

@section('css')
<style>
.form-card {
    background-color: #fff;
    border-radius: 15px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    padding: 25px;
}
.form-section-title {
    font-size: 16px;
    font-weight: 600;
    color: #0d6efd;
    margin-bottom: 15px;
    border-bottom: 2px solid #e9ecef;
    padding-bottom: 5px;
}
label.form-label {
    font-weight: 500;
    color: #333;
}
input.form-control, select.form-select, textarea.form-control {
    border-radius: 10px;
    padding: 10px 14px;
    min-height: 45px;
    width: 100%;
}
.option-row {
    border: 1px dashed #ddd;
    padding: 10px;
    border-radius: 10px;
}
.sub-option {
    margin-right: 25px;
    margin-top: 8px;
}
</style>
@endsection

@section('content')
<div class="form-card">

{{-- ── Quick Banner: Duplicate Whole Section / Category ── --}}
<div class="d-flex align-items-center justify-content-between p-3 mb-4 rounded-3 border flex-wrap gap-3" style="background: linear-gradient(135deg, #1f232b 0%, #2e333d 100%); color: #fff; box-shadow: 0 4px 15px rgba(0,0,0,0.08);">
    <div class="d-flex align-items-center gap-3">
        <div style="width:44px; height:44px; border-radius:12px; background:rgba(248,180,0,0.15); border:1px solid rgba(248,180,0,0.3); color:#F8B400; display:flex; align-items:center; justify-content:center; font-size:1.4rem;">
            <i class="bx bx-duplicate"></i>
        </div>
        <div>
            <div class="fw-bold" style="color:#F8B400; font-size:1.02rem;">هل تريد نسخ قسم كامل بأسئلته؟</div>
            <div style="color:#c5c9d2; font-size:0.84rem;">بدلاً من إضافة الأسئلة يدوياً، يمكنك نسخ قسم كامل بجميع أسئلته وخياراته الرئيسية والفرعية ووضعها تحت الفئة المختارة فوراً.</div>
        </div>
    </div>
    <button type="button" class="btn fw-bold px-3 py-2 shadow-sm open-dup-section-modal" id="btnOpenDupSectionModal" style="background:#F8B400; color:#1a1d23; border-radius:10px; font-size:0.92rem; border:none;">
        <i class="bx bx-duplicate me-1"></i> نسخ قسم كامل الآن
    </button>
</div>

<form action="{{ route('questions.store') }}" method="POST" enctype="multipart/form-data">
@csrf

{{-- ===================== بيانات السؤال ===================== --}}
<h6 class="form-section-title">📂 بيانات السؤال</h6>
<div class="row g-3">

    <div class="col-6">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <label class="form-label mb-0">الفئة</label>
            <a href="javascript:void(0)" class="text-primary small fw-bold text-decoration-none open-dup-section-modal" title="نسخ أسئلة قسم كامل هنا">
                <i class="bx bx-duplicate"></i> نسخ أسئلة قسم كامل هنا
            </a>
        </div>
        <select name="category_id" class="form-select" required>
            <option value="">اختر</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}">{{ $category->name_ar }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-6">
        <label class="form-label">نوع السؤال</label>
        <select name="type" id="typeSelect" class="form-select" required>
            <option value="">اختر</option>
            <option value="singleChoiceCard">اختيار واحد - كروت</option>
            <option value="singleChoiceChip">اختيار واحد - Chip</option>
            <option value="singleChoiceChipWithImage">Chip مع صورة</option>
            <option value="singleChoiceDropdown">Dropdown</option>
            <option value="multiSelection">اختيارات متعددة</option>
            <option value="counterInput">عداد</option>
            <option value="dateCountInput">تاريخ</option>
            <option value="singleSelectionSlider">Slider</option>
            <option value="valueRangeSlider">Slider مدى</option>
            <option value="rating">تقييم</option>
            <option value="price">سعر</option>
            <option value="rateTypeSelection">rate Type Selection</option>
            <option value="productAges">product Ages</option>
            <option value="dropdown">dropdown</option>
            <option value="number">number</option>
            <option value="timeCount">timeCount</option>
            <option value="count">count</option>
            <option value="typeSelect">typeSelect</option>
            <option value="text">text</option>
            <option value="note">note</option>
            <option value="progress">Progress</option>
            <option value="warningLights">لمبات التنبيه (نعم/لا + اختيار متعدد)</option>
        </select>
    </div>
    <div class="col-6">
        <label class="form-label">نوع المجموعة</label>
        <select name="group_type" class="form-select" required>
            <option value="first" {{ old('group_type') == 'first' ? 'selected' : '' }}>First</option>
            <option value="main" {{ old('group_type') == 'main' ? 'selected' : '' }}>Main</option>
            <option value="secondary" {{ old('group_type') == 'secondary' ? 'selected' : '' }}>Secondary</option>
        </select>
    </div>

    <div class="col-6">
        <label class="form-label">نوع الاستخدام</label>
        <select name="flow" class="form-select" required>
            <option value="valuation">تثمين فقط</option>
            <option value="market">السوق فقط</option>
            <option value="both">الاثنين</option>
        </select>
    </div>

    <div class="col-6 d-flex align-items-center mt-4">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="is_required" id="isRequiredSwitch" value="1" checked>
            <label class="form-check-label fw-bold" for="isRequiredSwitch">هل السؤال إجباري؟ (Is Required)</label>
        </div>
    </div>

    <div class="col-6">
        <label class="form-label">السؤال عربي</label>
        <input type="text" name="question_ar" class="form-control" required>
    </div>

    <div class="col-6">
        <label class="form-label">السؤال إنجليزي</label>
        <input type="text" name="question_en" class="form-control">
    </div>

    <div class="col-12">
        <label class="form-label">الوصف عربي</label>
        <textarea name="description_ar" class="form-control"></textarea>
    </div>

    <div class="col-12">
        <label class="form-label">الوصف إنجليزي</label>
        <textarea name="description_en" class="form-control"></textarea>
    </div>

    <div class="col-6">
        <label class="form-label">المرحلة</label>
        <select name="stageing" class="form-select">
            <option value="">اختر المرحلة</option>
            @foreach($steps as $step)
                <option value="{{ $step->id }}"
                    {{ old('stageing', $question->stageing ?? '') == $step->id ? 'selected' : '' }}>
                    {{ $step->name_ar }}
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-6">
        <label class="form-label">ترتيب السؤال</label>
        <input type="number" name="order" class="form-control" placeholder="رقم ترتيب السؤال" value="1">
    </div>


</div>

{{-- ===================== Settings ===================== --}}
<h6 class="form-section-title mt-4">⚙️ إعدادات العرض</h6>
<div class="row g-3">
    <div class="col-6">
        <label class="form-label">Hint عربي</label>
        <input type="text" name="settings[hint][ar]" class="form-control">
    </div>
    <div class="col-6">
        <label class="form-label">Hint إنجليزي</label>
        <input type="text" name="settings[hint][en]" class="form-control">
    </div>
    <div class="col-6">
        <label class="form-label">Title Description عربي</label>
        <input type="text" name="settings[titleDescription][ar]" class="form-control">
    </div>
    <div class="col-6">
        <label class="form-label">Title Description إنجليزي</label>
        <input type="text" name="settings[titleDescription][en]" class="form-control">
    </div>
    <div class="col-6 d-flex align-items-center gap-2">
        <input type="checkbox" name="settings[addSearch]" value="1">
        <label class="form-label mb-0">تفعيل البحث</label>
    </div>
    <div class="col-6 d-flex align-items-center gap-2" id="cupertinoRow" style="display:none">
        <input type="checkbox" name="settings[useCupertinoPicker]" value="1">
        <label class="form-label mb-0">Cupertino Picker</label>
    </div>
</div>

{{-- ===================== Options ===================== --}}
<div id="optionsSection" style="display:none">
<h6 class="form-section-title mt-4">🧩 الخيارات</h6>
<div id="optionsList"></div>
<button type="button" class="btn btn-sm btn-secondary mt-2" onclick="addOption()">إضافة خيار</button>
</div>

{{-- ===================== Slider ===================== --}}
<div id="sliderSettings" style="display:none">
<h6 class="form-section-title mt-4">🎚️ إعدادات السلايدر</h6>
<div class="row g-3">
    <div class="col-4"><input type="number" name="min_value" class="form-control" placeholder="Min"></div>
    <div class="col-4"><input type="number" name="max_value" class="form-control" placeholder="Max"></div>
    <div class="col-4"><input type="number" name="step" class="form-control" value="1"></div>
</div>
</div>

<div class="text-end mt-4">
    <button class="btn btn-primary">💾 حفظ</button>
</div>

</form>
</div>

{{-- ===================== JS ===================== --}}
<script>
const optionTypes = [
                'singleChoiceCard','singleChoiceChip','singleChoiceChipWithImage',
                'singleChoiceDropdown','multiSelection','counterInput','dateCountInput',
                'singleSelectionSlider','valueRangeSlider','rating','price','progress','rateTypeSelection','productAges',
                'dropdown','number','timeCount','count','text','note','typeSelect','warningLights'
];
const sliderTypes = [];

document.getElementById('typeSelect').addEventListener('change', function () {
    const type = this.value;
    document.getElementById('optionsSection').style.display =
        optionTypes.includes(type) ? 'block' : 'none';

    document.getElementById('sliderSettings').style.display =
        sliderTypes.includes(type) ? 'block' : 'none';

    document.getElementById('cupertinoRow').style.display =
        type === 'dateCountInput' ? 'flex' : 'none';
});

function addOption() {
    const html = `
    <div class="option-row mb-2 p-2 border rounded">
        <input name="options_ar[]" class="form-control mb-1" placeholder="خيار عربي">
        <input name="options_en[]" class="form-control mb-1" placeholder="خيار EN">
        <input type="text" name="options_description_ar[]" class="form-control mb-1" placeholder="وصف عربي">
        <input type="text" name="options_description_en[]" class="form-control mb-1" placeholder="وصف EN">

        <input type="number" name="options_order[]" class="form-control mb-1" placeholder="Order">
        <input type="file" name="options_image[]" class="form-control mb-1" accept="image/*">
        <input type="number" name="options_min[]" class="form-control mb-1" placeholder="Min">
        <input type="number" name="options_max[]" class="form-control mb-1" placeholder="Max">
        <input type="text" name="options_price[]" class="form-control mb-1" placeholder="Price">
        <input type="text" name="options_badge[]" class="form-control mb-1" placeholder="Badge (مثال: monthly,best,ai)">
        <select name="options_status[]" class="form-select mb-1" title="حالة الخيار (Status)">
            <option value="1" selected>الحالة (Status): true (مفعّل)</option>
            <option value="0">الحالة (Status): false (غير مفعّل)</option>
        </select>
        <input type="text" name="options_subOptionsTitle[]" class="form-control mb-1" placeholder="عنوان الأسئلة الفرعية">

        <div class="sub-options-list ms-3 mt-2"></div>
        <button type="button" class="btn btn-sm btn-info mt-1" onclick="addSubOption(this)">إضافة سؤال فرعي</button>
        <button type="button" class="btn btn-sm btn-danger mt-1" onclick="this.parentElement.remove()">حذف الخيار الرئيسي</button>
    </div>`;
    document.getElementById('optionsList').insertAdjacentHTML('beforeend', html);
}


function addSubOption(btn) {
    const optionRow = btn.closest('.option-row');
    const optionIndex = [...document.querySelectorAll('.option-row')].indexOf(optionRow);
    const container = optionRow.querySelector('.sub-options-list');
    const html = `
    <div class="sub-option mb-1 d-flex gap-2 align-items-center flex-wrap">
        <input name="sub_options_ar[${optionIndex}][]" class="form-control" placeholder="سؤال فرعي عربي" style="flex:1;min-width:160px;">
        <input name="sub_options_en[${optionIndex}][]" class="form-control" placeholder="سؤال فرعي EN" style="flex:1;min-width:160px;">
        <select name="sub_options_status[${optionIndex}][]" class="form-select" style="width: 120px;" title="Status">
            <option value="1" selected>true</option>
            <option value="0">false</option>
        </select>
        <input type="number" name="sub_options_order[${optionIndex}][]" class="form-control" placeholder="Order" style="width: 70px;">
        <button type="button" class="btn btn-sm btn-danger" onclick="this.parentElement.remove()">حذف</button>
    </div>`;
    container.insertAdjacentHTML('beforeend', html);
}
</script>

@include('questions.partials.duplicate-section-modal')
@endsection
