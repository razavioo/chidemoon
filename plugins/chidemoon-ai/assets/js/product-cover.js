(() => {
	const box = document.querySelector('[data-chidemoon-cover]');
	if (!box) return;

	const path = '/chidemoon-ai/v1/products/' + box.dataset.chidemoonCover + '/cover';
	const generate = box.querySelector('[data-cover-generate]');
	const apply = box.querySelector('[data-cover-apply]');
	const status = box.querySelector('[data-cover-status]');
	const preview = box.querySelector('[data-cover-preview]');
	let job = null;
	let timer;

	function editor() {
		return {
			name: document.querySelector('#title')?.value.trim() || '',
			featured: Math.max(0, Number(document.querySelector('#_thumbnail_id')?.value) || 0),
			gallery: (document.querySelector('#product_image_gallery')?.value || '')
				.split(',').map(Number).filter((id) => id > 0),
		};
	}

	function updateMedia(result) {
		const featured = document.querySelector('#postimagediv .inside');
		if (featured) featured.innerHTML = result.featured_html;
		const mediaPost = wp.media?.view?.settings?.post;
		if (mediaPost) mediaPost.featuredImageId = result.featured;
		const gallery = document.querySelector('#product_image_gallery');
		const list = document.querySelector('#product_images_container .product_images');
		if (!gallery || !list) return;
		gallery.value = result.gallery.map((photo) => photo.id).join(',');
		const existing = new Map(Array.from(list.children).map((item) => [Number(item.dataset.attachment_id), item]));
		const removeLabel = document.querySelector('.add_product_images a')?.dataset.text || 'حذف عکس';
		list.replaceChildren(...result.gallery.map((photo) => {
			if (existing.has(photo.id)) return existing.get(photo.id);
			const item = document.createElement('li');
			item.className = 'image';
			item.dataset.attachment_id = photo.id;
			item.innerHTML = photo.image;
			const actions = item.appendChild(document.createElement('ul'));
			actions.className = 'actions';
			const link = actions.appendChild(document.createElement('li')).appendChild(document.createElement('a'));
			link.href = '#';
			link.className = 'delete tips';
			link.dataset.tip = removeLabel;
			link.textContent = removeLabel;
			return item;
		}));
	}

	function render(result) {
		job = result.job;
		if (!job) return;
		const pending = ['queued', 'generating'].includes(job.state);
		const reviewable = ['review_required', 'approved'].includes(job.state);
		generate.disabled = pending;
		generate.textContent = pending ? 'در حال ساخت کاور…' : 'ساخت پیش‌نمایش تازه';
		preview.hidden = !job.preview;
		if (job.preview) preview.src = job.preview;
		apply.hidden = !reviewable || !job.matched || box.dataset.apply !== '1';
		if (pending) {
			status.textContent = 'کاور در حال ساخت است. می‌توانید بعداً به همین محصول برگردید.';
		} else if (reviewable) {
			status.textContent = job.matched
				? 'پیش‌نمایش آماده است. جزئیات محصول را در تصویر بررسی کنید.'
				: job.details || 'تطابق تصویر با محصول تأیید نشد.';
		} else if (job.state === 'applied') {
			status.textContent = 'کاور به‌عنوان تصویر شاخص ثبت شد.';
		} else {
			status.textContent = job.error || 'ساخت کاور انجام نشد. دوباره تلاش کنید.';
		}
		if (pending) timer = setTimeout(refresh, 4000);
	}

	async function refresh() {
		clearTimeout(timer);
		try {
			render(await wp.apiFetch({ path }));
		} catch {
			timer = setTimeout(refresh, 6000);
		}
	}

	generate.addEventListener('click', async () => {
		const data = editor();
		if (!data.name || !(data.featured || data.gallery.length)) {
			status.textContent = 'نام محصول و حداقل یک عکس واقعی وارد کنید.';
			return;
		}
		generate.disabled = true;
		apply.hidden = true;
		status.textContent = 'در حال ارسال درخواست…';
		try {
			render(await wp.apiFetch({ path, method: 'POST', data }));
		} catch (error) {
			status.textContent = error.message || 'درخواست ساخت ثبت نشد. دوباره تلاش کنید.';
			generate.disabled = false;
		}
	});

	apply.addEventListener('click', async () => {
		if (!job) return;
		const current = editor();
		if (current.name !== job.editor.name || current.featured !== job.editor.featured
			|| current.gallery.join(',') !== job.editor.gallery.join(',')) {
			status.textContent = 'نام یا گالری فرم تغییر کرده است. یک پیش‌نمایش تازه بسازید.';
			return;
		}
		apply.disabled = true;
		generate.disabled = true;
		try {
			updateMedia(await wp.apiFetch({ path: path + '/apply', method: 'POST', data: { job_id: job.id } }));
			render({ job: { ...job, state: 'applied' } });
		} catch (error) {
			status.textContent = error.message || 'کاور ذخیره نشد. دوباره تلاش کنید.';
		} finally {
			apply.disabled = false;
			generate.disabled = false;
		}
	});

	refresh();
})();
