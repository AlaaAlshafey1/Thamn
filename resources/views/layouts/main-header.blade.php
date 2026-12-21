<!-- main-header opened -->
<div class="main-header sticky side-header nav nav-item">
	<div class="container-fluid">

		<div class="main-header-left ">
			<div class="responsive-logo">
				<a href="{{ url('/' . $page = 'index') }}"><img src="{{URL::asset('assets/img/Logo-black.png')}}"
						class="logo-1" alt="logo"></a>
			</div>
			<div class="app-sidebar__toggle" data-toggle="sidebar">
				<a class="open-toggle" href="#"><i class="header-icon fe fe-align-left"></i></a>
				<a class="close-toggle" href="#"><i class="header-icons fe fe-x"></i></a>
			</div>
			<div class="main-header-center mr-3 d-sm-none d-md-none d-lg-block">
				<input class="form-control" placeholder="Search for anything..." type="search"> <button class="btn"><i
						class="fas fa-search d-none d-md-block"></i></button>
			</div>
		</div>

		<div class="main-header-right">

			<div class="nav nav-item  navbar-nav-right ml-auto">

				<div class="nav-item d-flex align-items-center">
					<button type="button" id="thamnThemeToggleBtn" class="thamn-theme-toggle" onclick="toggleThamnTheme()" title="تبديل الوضع الليلي / النهاري" aria-label="تبديل الوضع الليلي والنهاري">
						<i class="bx bx-sun" id="thamnThemeToggleIcon"></i>
					</button>
				</div>

				<div class="dropdown nav-item main-header-notification" id="thamnNotifDropdown">
					<a class="new nav-link position-relative" href="#" id="thamnNotifBellBtn" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
						<svg xmlns="http://www.w3.org/2000/svg" class="header-icon-svgs" viewBox="0 0 24 24" fill="none"
							stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
							class="feather feather-bell">
							<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
							<path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
						</svg>
						<span class="pulse d-none" id="thamnNotifPulse"></span>
						<span class="thamn-notif-badge d-none" id="thamnNotifBadge">0</span>
					</a>
					<div class="dropdown-menu thamn-notif-menu">
						<div class="menu-header-content text-right thamn-notif-header">
							<div class="d-flex align-items-center justify-content-between">
								<h6 class="dropdown-title mb-0 tx-15 text-white font-weight-bold">الإشعارات</h6>
								<button type="button" class="badge badge-pill thamn-mark-all-btn border-0" onclick="markAllAdminNotifsRead(event)">
									تحديد الكل كمقروء
								</button>
							</div>
							<p class="dropdown-title-text subtext mb-0 text-white op-8 pt-1 tx-12" id="thamnNotifUnreadText">
								جاري تحميل الإشعارات...
							</p>
						</div>
						<div class="thamn-notif-scroll" id="thamnNotifList">
							<div class="text-center py-4 text-muted" style="font-size:0.85rem;">
								<i class="bx bx-loader-alt bx-spin"></i> جاري تحميل الإشعارات...
							</div>
						</div>
						<div class="thamn-notif-loadmore d-none" id="thamnNotifLoadMoreWrap">
							<button type="button" class="btn btn-sm btn-block thamn-loadmore-btn" id="thamnNotifLoadMoreBtn">
								<i class="bx bx-chevron-down"></i> عرض المزيد
							</button>
						</div>
						<div class="dropdown-footer thamn-notif-footer">
							<a href="{{ route('admin.activity-notifications.index') }}">
								<i class="bx bx-list-ul"></i> عرض جميع الإشعارات
							</a>
						</div>
					</div>
				</div>
				<div class="nav-item full-screen fullscreen-button">
					<a class="new nav-link full-screen-link" href="#"><svg xmlns="http://www.w3.org/2000/svg"
							class="header-icon-svgs" viewBox="0 0 24 24" fill="none" stroke="currentColor"
							stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
							class="feather feather-maximize">
							<path
								d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3">
							</path>
						</svg></a>
				</div>
				<div class="dropdown main-profile-menu nav nav-item nav-link">
					<a class="profile-user d-flex" href=""><img alt=""
							src="{{URL::asset('assets/img/Logo-black.png')}}"></a>
					<div class="dropdown-menu">
						<div class="main-header-profile bg-primary p-3">
							<div class="d-flex wd-100p">
								<div class="main-img-user"><img alt="" src="{{URL::asset('assets/img/Logo-black.png')}}"
										class=""></div>
								<div class="mr-3 my-auto">
									<h6>{{ auth()->user()->name }}</h6>
									<span>{{  auth()->user()->getRoleNames()->first() }}</span>
								</div>
							</div>
						</div>
						{{-- <a class="dropdown-item" href=""><i class="bx bx-user-circle"></i>Profile</a>
						<a class="dropdown-item" href=""><i class="bx bx-cog"></i> Edit Profile</a>
						<a class="dropdown-item" href=""><i class="bx bxs-inbox"></i>Inbox</a>
						<a class="dropdown-item" href=""><i class="bx bx-envelope"></i>Messages</a>
						<a class="dropdown-item" href=""><i class="bx bx-slider-alt"></i> Account Settings</a> --}}
						<a class="dropdown-item" href="#"
							onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
							<i class="bx bx-log-out"></i> تسجيل الخروج
						</a>

						<form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
							@csrf
						</form>
					</div>
				</div>

			</div>

		</div>

	</div>

</div>
<!-- /main-header -->