@extends('layouts.master')
@section('title', 'إدارة الخبراء')

@section('css')
<!-- DataTables -->
<link href="{{ URL::asset('assets/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
<link href="{{ URL::asset('assets/plugins/datatable/css/buttons.bootstrap5.min.css') }}" rel="stylesheet" />

<style>
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 30px;
    }

    .dt-buttons .btn {
        background-color: #c1953e !important;
        border: none !important;
        color: #fff !important;
        border-radius: 8px !important;
        padding: 6px 12px !important;
    }

    .dt-buttons .btn:hover {
        background-color: #a67f31 !important;
    }

    @media (max-width: 768px) {
        .page-header {
            gap: 12px;
        }
        .dataTables_wrapper .d-flex.justify-content-between {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 10px;
        }
        .dataTables_wrapper .dataTables_filter input {
            width: 100% !important;
            margin-right: 0 !important;
        }
        #usersTable th,
        #usersTable td {
            white-space: nowrap;
            font-size: 13px;
            padding: 8px 6px;
        }
    }
</style>
@endsection

@section('page-header')
<div class="page-header py-3 px-3 mt-3 mb-3 bg-white shadow-sm rounded-3 border d-flex justify-content-between align-items-center flex-wrap gap-3" style="direction: rtl;">
    <div class="d-flex flex-column">
        <h4 class="content-title mb-1 fw-bold text-primary">إدارة الخبراء</h4>
        <small class="text-muted">عرض جميع الخبراء والتحكم بهم</small>
    </div>

    <div class="d-flex flex-wrap justify-content-start gap-2">
        @can('users_create')
            <a href="{{ route('experts.create') }}" class="btn btn-primary btn-sm d-flex align-items-center gap-1" style="background-color:#c1953e; border-color:#c1953e;">
                <i class="bx bx-plus-circle fs-5"></i> <span>إضافة خبير جديد</span>
            </a>
        @endcan
    </div>
</div>
@endsection

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="card-title mb-0">قائمة الخبراء</h5>
            <small class="text-muted">عرض جميع الخبراء مع بياناتهم بترتيب تسلسلي</small>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="text-muted small fw-bold">الترتيب:</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="ترتيب الخبراء">
                <a href="{{ route('experts.index', ['sort' => 'desc']) }}"
                   class="btn {{ ($sort ?? 'desc') === 'desc' ? 'btn-primary' : 'btn-outline-secondary' }}"
                   @if(($sort ?? 'desc') === 'desc') style="background-color:#c1953e; border-color:#c1953e;" @endif>
                    <i class="bx bx-sort-down"></i> الأحدث للأقدم
                </a>
                <a href="{{ route('experts.index', ['sort' => 'asc']) }}"
                   class="btn {{ ($sort ?? 'desc') === 'asc' ? 'btn-primary' : 'btn-outline-secondary' }}"
                   @if(($sort ?? 'desc') === 'asc') style="background-color:#c1953e; border-color:#c1953e;" @endif>
                    <i class="bx bx-sort-up"></i> الأقدم للأحدث
                </a>
            </div>
        </div>
    </div>

    <div class="card-body">
        <div class="table-responsive">
            <table id="usersTable" class="table table-hover table-striped text-center align-middle">
                <thead class="bg-light">
                    <tr>
                        <th>#</th>
                        <th>الصورة</th>
                        <th>الاسم</th>
                        <th>رقم العضوية</th>
                        <th>المدينة</th>
                        <th>البريد الإلكتروني</th>
                        <th>القسم</th>
                        <th>تاريخ التسجيل</th>
                        <th>عدد الطلبات</th>
                        <th>الرصيد</th>
                        <th>الحالة</th>
                        <th>التحكم</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $key => $user)
                        <tr>
                            <td class="seq-col fw-bold">{{ $key + 1 }}</td>
                            <td>
                                <img src="{{ $user->avatar_url }}"
                                    onerror="this.onerror=null;this.src='{{ asset('assets/img/Logo-black.png') }}';this.style.objectFit='contain';"
                                    width="44" height="44" class="rounded-circle border"
                                    style="object-fit:{{ $user->has_custom_avatar ? 'cover' : 'contain' }}; background:#fff; padding:{{ $user->has_custom_avatar ? '0' : '4px' }};"
                                    alt="{{ $user->first_name }} {{ $user->last_name }}">
                            </td>
                            <td>
                                <div class="fw-bold">{{ $user->first_name }} {{ $user->last_name }}</div>
                                @if($user->phone)<small class="text-muted d-block" style="direction:ltr;">{{ $user->phone }}</small>@endif
                            </td>
                            <td>
                                <span class="badge" style="background: rgba(193, 149, 62, 0.12); color: #c1953e; font-weight: 700; border: 1px solid rgba(193, 149, 62, 0.3); font-size: 13px; padding: 5px 8px;">
                                    #{{ $user->membership_number ?? '-' }}
                                </span>
                            </td>
                            <td>
                                <span class="text-dark fw-medium">{{ $user->city ?? ($user->declaration?->city ?? '-') }}</span>
                            </td>
                            <td>{{ $user->email }}</td>
                            <td>
                                @if($user->category)
                                    <span class="badge bg-primary-transparent text-primary">{{ $user->category->name_ar ?? $user->category->name_en }}</span>
                                @else
                                    <span class="text-muted">لم يحدد</span>
                                @endif
                            </td>
                            <td data-order="{{ $user->created_at?->timestamp ?? 0 }}">
                                <small class="text-muted">{{ $user->created_at?->format('Y-m-d') ?? '-' }}</small>
                            </td>
                            <td>{{ $user->expert_orders_count }}</td>
                            <td>{{ $user->balance ?? 0 }} SAR</td>
                            <td>
                                @if($user->is_active)
                                    <span class="badge bg-success">نشط</span>
                                @else
                                    <span class="badge bg-danger">غير نشط</span>
                                @endif
                            </td>
                            <td>
                                <div class="btn-group">
                                    <a href="{{ route('experts.membership-card', $user->id) }}" target="_blank"
                                       class="btn btn-outline-primary btn-sm" title="بطاقة العضوية"
                                       style="border-color:#c1953e; color:#c1953e;">
                                        <i class="bx bx-id-card"></i>
                                    </a>

                                    @can('users_edit')
                                        <a href="{{ route('experts.edit', $user->id) }}" class="btn btn-outline-warning btn-sm" title="تعديل">
                                            <i class="bx bx-edit-alt"></i>
                                        </a>
                                    @endcan

                                    @can('experts_view')
                                        <a href="{{ route('experts.show', $user->id) }}" class="btn btn-outline-info btn-sm" title="عرض التفاصيل">
                                            <i class="bx bx-show"></i>
                                        </a>
                                    @endcan

                                    @can('users_delete')
                                        <form action="{{ route('users.destroy', $user->id) }}" method="POST" class="d-inline" onsubmit="return confirm('هل أنت متأكد من الحذف؟')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="حذف">
                                                <i class="bx bx-trash"></i>
                                            </button>
                                        </form>
                                    @endcan

                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@section('js')
<!-- DataTables Scripts -->
<script src="{{ URL::asset('assets/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
<script src="{{ URL::asset('assets/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>

<!-- Buttons Extension -->
<script src="https://cdn.datatables.net/buttons/2.3.6/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.print.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.colVis.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    let table = $('#usersTable').DataTable({
        language: { url: '//cdn.datatables.net/plug-ins/1.13.1/i18n/ar.json' },
        pageLength: 10,
        order: [],
        columnDefs: [
            { orderable: false, targets: [0, 1, 11] }
        ],
        dom: '<"d-flex justify-content-between align-items-center mb-3"<"btn-left"B><"search-box"f>>rtip',
        buttons: [
            { extend: 'copy', text: '📋 نسخ', className: 'btn-sm mx-1' },
            { extend: 'excel', text: '📊 Excel', className: 'btn-sm mx-1' },
            { extend: 'pdf', text: '📄 PDF', className: 'btn-sm mx-1' },
            { extend: 'print', text: '🖨️ طباعة', className: 'btn-sm mx-1' }
        ],
    });

    // إعادة الترقيم التسلسلي تلقائياً عند الفرز أو البحث
    table.on('order.dt search.dt', function() {
        let i = 1;
        table.cells(null, 0, { search: 'applied', order: 'applied' }).every(function() {
            this.data(i++);
        });
    }).draw();

    $('.dt-buttons').addClass('d-flex flex-wrap gap-2 align-items-center');
});
</script>
@endsection
