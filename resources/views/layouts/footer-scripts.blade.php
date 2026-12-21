<!-- Back-to-top -->
<a href="#top" id="back-to-top"><i class="las la-angle-double-up"></i></a>
<!-- JQuery min js -->
<script src="{{URL::asset('assets/plugins/jquery/jquery.min.js')}}"></script>
<!-- Bootstrap Bundle js -->
<script src="{{URL::asset('assets/plugins/bootstrap/js/bootstrap.bundle.min.js')}}"></script>
<!-- Ionicons js -->
<script src="{{URL::asset('assets/plugins/ionicons/ionicons.js')}}"></script>
<!-- Moment js -->
<script src="{{URL::asset('assets/plugins/moment/moment.js')}}"></script>

<!-- Rating js-->
<script src="{{URL::asset('assets/plugins/rating/jquery.rating-stars.js')}}"></script>
<script src="{{URL::asset('assets/plugins/rating/jquery.barrating.js')}}"></script>

<!--Internal  Perfect-scrollbar js -->
<script src="{{URL::asset('assets/plugins/perfect-scrollbar/perfect-scrollbar.min.js')}}"></script>
<script src="{{URL::asset('assets/plugins/perfect-scrollbar/p-scroll.js')}}"></script>
<!--Internal Sparkline js -->
<script src="{{URL::asset('assets/plugins/jquery-sparkline/jquery.sparkline.min.js')}}"></script>
<!-- Custom Scroll bar Js-->
<script src="{{URL::asset('assets/plugins/mscrollbar/jquery.mCustomScrollbar.concat.min.js')}}"></script>
<!-- right-sidebar js -->
<script src="{{URL::asset('assets/plugins/sidebar/sidebar-rtl.js')}}"></script>
<script src="{{URL::asset('assets/plugins/sidebar/sidebar-custom.js')}}"></script>
<!-- Eva-icons js -->
<script src="{{URL::asset('assets/js/eva-icons.min.js')}}"></script>
@yield('js')
<!-- Sticky js -->
<script src="{{URL::asset('assets/js/sticky.js')}}"></script>
<!-- custom js -->
<script src="{{URL::asset('assets/js/custom.js')}}"></script><!-- Left-menu js-->
<script src="{{URL::asset('assets/plugins/side-menu/sidemenu.js')}}"></script>
<script>
	(function () {
		function syncThamnThemeIcon() {
			var icon = document.getElementById('thamnThemeToggleIcon');
			var btn = document.getElementById('thamnThemeToggleBtn');
			if (!icon) return;
			var isDark = document.body.classList.contains('dark-theme');
			icon.className = isDark ? 'bx bx-sun' : 'bx bx-moon';
			if (btn) {
				btn.title = isDark ? 'التبديل للوضع النهاري' : 'التبديل للوضع الليلي';
			}
		}

		window.toggleThamnTheme = function () {
			var isDark = document.body.classList.toggle('dark-theme');
			try {
				localStorage.setItem('thamn_admin_theme', isDark ? 'dark' : 'light');
			} catch (e) {}
			syncThamnThemeIcon();
		};

		document.addEventListener('DOMContentLoaded', syncThamnThemeIcon);
		syncThamnThemeIcon();
	})();

	/* ─── Live Admin Activity Notifications (10 by 10 + Interactive) ─── */
	(function () {
		var notifState = { page: 1, loading: false, unreadCount: 0 };
		var feedUrl    = @json(route('admin.activity-notifications.feed'));
		var readUrl    = @json(route('admin.activity-notifications.read'));
		var readAllUrl = @json(route('admin.activity-notifications.readAll'));
		var csrfToken  = @json(csrf_token());

		function escapeHtml(str) {
			return String(str || '')
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;')
				.replace(/"/g, '&quot;')
				.replace(/'/g, '&#039;');
		}

		function updateUnreadUi(count) {
			count = Math.max(0, parseInt(count || 0, 10));
			notifState.unreadCount = count;
			var badge = document.getElementById('thamnNotifBadge');
			var pulse = document.getElementById('thamnNotifPulse');
			var text  = document.getElementById('thamnNotifUnreadText');
			if (badge) {
				if (count > 0) {
					badge.textContent = count > 99 ? '99+' : String(count);
					badge.classList.remove('d-none');
				} else {
					badge.classList.add('d-none');
				}
			}
			if (pulse) {
				if (count > 0) pulse.classList.remove('d-none');
				else pulse.classList.add('d-none');
			}
			if (text) {
				text.textContent = count > 0
					? ('لديك ' + count + ' إشعار غير مقروء')
					: 'جميع الإشعارات مقروءة';
			}
		}

		function setLoadMoreLoading(isLoading) {
			var btn = document.getElementById('thamnNotifLoadMoreBtn');
			if (!btn) return;
			btn.disabled = !!isLoading;
			btn.innerHTML = isLoading
				? '<i class="bx bx-loader-alt bx-spin"></i> جاري التحميل...'
				: '<i class="bx bx-chevron-down"></i> عرض المزيد';
		}

		function renderItems(items, append) {
			var list = document.getElementById('thamnNotifList');
			if (!list) return;

			if (!append && (!items || items.length === 0)) {
				list.innerHTML = '<div class="text-center py-4 text-muted" style="font-size:0.85rem;"><i class="bx bx-bell-off d-block mb-1" style="font-size:28px;opacity:0.5;"></i>لا توجد إشعارات حالياً</div>';
				return;
			}

			var html = '';
			items.forEach(function (item) {
				var unreadClass = item.is_read ? '' : ' unread';
				var dot = item.is_read ? '' : '<span class="thamn-unread-dot" style="width:8px;height:8px;border-radius:50%;background:#c1953e;flex-shrink:0;margin-top:6px;"></span>';
				html += '<a href="' + escapeHtml(item.url) + '" class="thamn-notif-item js-admin-notif-link' + unreadClass + '" data-notif-id="' + escapeHtml(item.id) + '" data-notif-url="' + escapeHtml(item.url) + '">'
					+ '<div class="thamn-notif-icon" style="background:' + escapeHtml(item.color) + ';"><i class="bx ' + escapeHtml(item.icon) + '"></i></div>'
					+ '<div class="thamn-notif-content">'
					+   '<div class="thamn-notif-title">' + escapeHtml(item.title) + '</div>'
					+   '<div class="thamn-notif-sub">' + escapeHtml(item.subtitle) + '</div>'
					+   '<div class="thamn-notif-time"><i class="bx bx-time-five"></i> ' + escapeHtml(item.time_human) + '</div>'
					+ '</div>'
					+ dot
					+ '</a>';
			});

			if (append) {
				list.insertAdjacentHTML('beforeend', html);
				list.scrollTop = list.scrollHeight;
			} else {
				list.innerHTML = html;
			}
		}

		window.loadAdminNotifications = function (page, append) {
			if (notifState.loading) return;
			var list = document.getElementById('thamnNotifList');
			if (!list) return;
			notifState.loading = true;
			page = page || 1;
			if (append) setLoadMoreLoading(true);

			fetch(feedUrl + '?page=' + page + '&per_page=10', {
				headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
				credentials: 'same-origin'
			})
			.then(function (r) { return r.json(); })
			.then(function (data) {
				notifState.loading = false;
				setLoadMoreLoading(false);
				if (!data || !data.status) return;
				notifState.page = data.page;
				updateUnreadUi(data.unread_count || 0);
				renderItems(data.items || [], !!append);

				var loadMoreWrap = document.getElementById('thamnNotifLoadMoreWrap');
				if (loadMoreWrap) {
					if (data.has_more) loadMoreWrap.classList.remove('d-none');
					else loadMoreWrap.classList.add('d-none');
				}
			})
			.catch(function () {
				notifState.loading = false;
				setLoadMoreLoading(false);
			});
		};

		window.markAllAdminNotifsRead = function (e) {
			if (e) {
				e.preventDefault();
				e.stopPropagation();
			}
			fetch(readAllUrl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'Accept': 'application/json',
					'X-CSRF-TOKEN': csrfToken
				},
				credentials: 'same-origin'
			}).then(function () {
				updateUnreadUi(0);
				document.querySelectorAll('.thamn-notif-item.unread, .notif-row-link.unread').forEach(function (el) {
					el.classList.remove('unread');
				});
				document.querySelectorAll('.thamn-unread-dot, .notif-unread-dot').forEach(function (dot) {
					dot.remove();
				});
			});
		};

		// منع إغلاق قائمة الإشعارات عند الضغط على "عرض المزيد" أو "تحديد الكل كمقروء"
		document.addEventListener('click', function (e) {
			// 1. زر "عرض المزيد" — يجلب 10 إشعارات إضافية عبر AJAX بدون إغلاق القائمة
			var loadMoreBtn = e.target.closest('#thamnNotifLoadMoreBtn');
			if (loadMoreBtn) {
				e.preventDefault();
				e.stopPropagation();
				window.loadAdminNotifications(notifState.page + 1, true);
				return;
			}

			// 2. الضغط على أي إشعار (في الجرس أو في صفحة عرض الكل) — ينقص العداد ويسجله مقروءاً ثم ينتقل للرابط
			var notifLink = e.target.closest('.js-admin-notif-link');
			if (notifLink) {
				e.preventDefault();
				var id  = notifLink.getAttribute('data-notif-id');
				var url = notifLink.getAttribute('data-notif-url') || notifLink.getAttribute('href');
				if (notifLink.classList.contains('unread')) {
					notifLink.classList.remove('unread');
					updateUnreadUi(notifState.unreadCount - 1);
				}
				if (id) {
					fetch(readUrl, {
						method: 'POST',
						headers: {
							'Content-Type': 'application/json',
							'Accept': 'application/json',
							'X-CSRF-TOKEN': csrfToken
						},
						credentials: 'same-origin',
						body: JSON.stringify({ id: id }),
						keepalive: true
					}).finally(function () {
						window.location.href = url;
					});
				} else {
					window.location.href = url;
				}
			}
		}, true);

		document.addEventListener('DOMContentLoaded', function () {
			window.loadAdminNotifications(1, false);
			setInterval(function () {
				if (notifState.page === 1) {
					window.loadAdminNotifications(1, false);
				}
			}, 60000);
		});
	})();
</script>