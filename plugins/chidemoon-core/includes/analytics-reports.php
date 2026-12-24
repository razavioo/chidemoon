<?php
defined( 'ABSPATH' ) || exit;

const CDM_SEARCH_WORDS = 'مبل مبلمان راحتی تخت خواب میز صندلی فرش پرده آباژور لوستر چراغ کتابخانه کمد دراور جاکفشی آینه کنسول تلویزیون عسلی جلو مبلی ناهار خوری چوبی مدرن کلاسیک سفید مشکی طوسی آشپزخانه دکوراسیون دیواری کوسن گلدان قالیچه تابلو ساعت پذیرایی چرمی اداری کودک';

function cdm_bot_request(): bool {
	$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
	return !$ua || (bool) preg_match('~bot|crawler|spider|headless|lighthouse|slurp|facebookexternalhit|python-requests|curl/|wget/|bingpreview|pagespeed|puppeteer|playwright~i',$ua);
}

// Only bounded dimensions enter the existing daily counters. No raw search strings.
function cdm_dimensions(array $data) {
	$event = $data['event'];
	$id = $data['id'] ?? 0;
	if ($event === 'click' && is_int($id) && $id>0 && get_post_type($id)==='product' && get_post_status($id)==='publish') {
		cdm_count_daily('out_'.$id);
		if (($data['detail'] ?? false) === true) cdm_count_daily('direct_'.$id);
	}
	if (!in_array($event,['view','product','search'],true)) return;
	cdm_count_daily(wp_is_mobile() ? 'mobile' : 'desktop');
	if ($event==='product') cdm_count_daily('detail_'.$id);
	if ($event==='view') {
		$look=$data['look'] ?? 0;
		$cat=$data['category'] ?? 0;
		if (is_int($look) && $look>0 && get_post_type($look)==='chidemoon_look' && get_post_status($look)==='publish')
			cdm_count_daily('scene_'.$look);
		if (is_int($cat) && $cat>0 && (term_exists($cat,'product_cat') || term_exists($cat,'category')))
			cdm_count_daily('category_'.$cat);
	}
	if ($event!=='search') return;
	$empty=($data['empty'] ?? false) === true;
	if ($empty) cdm_count_daily('empty');
	$q=$data['query'] ?? '';
	if (!is_string($q) || !$q || strlen($q)>150) return;
	$parts=explode(' ',$q);
	if (count($parts)>5 || array_diff($parts,explode(' ',CDM_SEARCH_WORDS))) return;
	cdm_count_daily('query_'.$q);
	if ($empty) cdm_count_daily('miss_'.$q);
}

function cdm_period() {
	$today=current_datetime()->setTime(0,0);
	$min=$today->modify('-29 days');
	$range=[];
	foreach (['from'=>$today->modify('-6 days'),'to'=>$today] as $key=>$default) {
		$value=$_GET[$key] ?? $default->format('Y-m-d');
		$date=is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)
			? DateTimeImmutable::createFromFormat('!Y-m-d',$value,wp_timezone()) : false;
		if (!$date || $date->format('Y-m-d')!==$value || $date<$min || $date>$today) wp_die('تاریخ خارج از محدوده است.');
		$range[]=$date;
	}
	if ($range[0]>$range[1]) wp_die('تاریخ شروع باید قبل از پایان باشد.');
	return $range;
}

// Read legacy localized day keys alongside ISO counters.
function cdm_day_rows($first,$last) {
	global $wpdb;
	$map=[];
	for ($day=$first->setTime(12,0);$day<=$last->setTime(12,0);$day=$day->modify('+1 day')) {
		$key=$day->format('Ymd');
		$map[$key]=$key;
		$map[wp_date('Ymd',$day->getTimestamp())]=$key;
	}
	$rows=$wpdb->get_results($wpdb->prepare(
		"SELECT SUBSTRING(option_name,11,8) stamp,SUBSTRING(option_name,20) metric,option_value
		 FROM {$wpdb->options} WHERE option_name LIKE %s",$wpdb->esc_like('cdm_daily_').'%'
	));
	foreach ($rows as $row) {
		if (!isset($map[$row->stamp])) continue;
		$row->day=$map[$row->stamp];
		yield $row;
	}
}

function cdm_report_data($start,$end) {
	global $wpdb;
	$length=$start->diff($end)->days+1;
	$prev=$start->modify("-$length days");
	$days=[];
	foreach (cdm_day_rows($prev,$end) as $record) {
		$key=$record->day;
		$metric=$record->metric;
		$n=(int)$record->option_value;
		$days[$key][$metric]=($days[$key][$metric]??0)+$n;
		if (in_array($metric,['view','search'],true) || str_starts_with($metric,'product_'))
			$days[$key]['views']=($days[$key]['views']??0)+$n;
	}
	$labels=['views'=>'بازدید صفحه','click'=>'کلیک خرید','mobile'=>'موبایل و تبلت','desktop'=>'دسکتاپ','search'=>'بازدید نتایج جست‌وجو','empty'=>'جست‌وجوی بدون نتیجه','login'=>'ورود اعضا','shown'=>'نمایش پیام','yes'=>'پذیرش','no'=>'رد']+cdm_shopping_metrics();
	$sum=[[],[]];
	$coverage=[0,0];
	$detail=[0,0];
	$daily=[['روز','بازدید','کلیک خرید','موبایل و تبلت','دسکتاپ']];
	for ($day=$prev;$day<=$end;$day=$day->modify('+1 day')) {
		$i=$day<$start?0:1;
		$row=$days[$day->format('Ymd')]??[];
		$has=isset($row['mobile']) || isset($row['desktop']);
		if ($row) $coverage[$i]++;
		if ($has) $detail[$i]++;
		foreach ($row as $k=>$n) $sum[$i][$k]=($sum[$i][$k]??0)+$n;
		if ($i) $daily[]=[$day->format('Y-m-d'),$row?($row['views']??0):'—',$row?($row['click']??0):'—',$has?($row['mobile']??0):'—',$has?($row['desktop']??0):'—'];
	}
	$summary=[['شاخص','این دوره','دوره قبل','تغییر']];
	foreach ($labels as $key=>$label) {
		$available=in_array($key,['mobile','desktop','empty'],true)?$detail:$coverage;
		$a=$available[1]?($sum[1][$key]??0):'—';
		$b=$available[0]===$length?($sum[0][$key]??0):'—';
		$diff=$available[1]===$length && is_int($b) && $b>0 ? round(100*($a-$b)/$b,1).'٪':'—';
		$summary[]=[$label,$a,$b,$diff];
	}
	$totals=$sum[1];
	arsort($totals);
	$products=[];
	$groups=['scene'=>'چیدمان‌ها','category'=>'دسته‌ها','query'=>'عبارت‌های جست‌وجو','miss'=>'بدون نتیجه'];
	$lists=array_fill_keys(array_keys($groups),[['عنوان','تعداد']]);
	foreach ($totals as $k=>$n) {
		[$type,$id]=array_pad(explode('_',$k,2),2,'');
		if (in_array($type,['product','out','direct','detail'],true) && ctype_digit($id)) $products[$id]=1;
		if (!isset($groups[$type])) continue;
		$title=$id;
		if ($type==='category') {
			$term=get_term((int)$id);
			$title=$term instanceof WP_Term?$term->name:'#'.$id;
		}
		if ($type==='scene') $title=get_the_title((int)$id)?:'#'.$id;
		$lists[$type][]=[$title,$n];
	}
	$items=[];
	foreach ($products as $id=>$unused) {
		$views=$totals['detail_'.$id]??0;
		$clicks=$totals['direct_'.$id]??0;
		$items[]=[$id,get_the_title($id),$totals['product_'.$id]??0,$detail[1]?($totals['out_'.$id]??0):'—',$detail[1]?$clicks:'—',$views?round(100*$clicks/$views,1).'٪':'—'];
	}
	usort($items,static fn($a,$b)=>[(int)$b[3],$b[2]]<=>[(int)$a[3],$a[2]]);
	array_unshift($items,['شناسه','محصول','بازدید','کل کلیک خرید','کلیک از صفحه محصول','نرخ کلیک صفحه']);
	$tables=['خلاصه'=>$summary,'روزانه'=>$daily,'محصولات'=>$items];
	foreach ($groups as $k=>$title) $tables[$title]=$lists[$k];
	return $tables;
}

add_action('admin_menu',static function(){
	add_dashboard_page('گزارش چیدمون','گزارش چیدمون','manage_options','cdm-reports','cdm_render_report');
});

function cdm_render_report() {
	[$start,$end]=cdm_period();
	$tables=cdm_report_data($start,$end);
	$export=wp_nonce_url(add_query_arg(['action'=>'cdm_xlsx','from'=>$start->format('Y-m-d'),'to'=>$end->format('Y-m-d')],admin_url('admin-post.php')),'cdm_xlsx');
	?>
	<div class="wrap cdm-report" dir="rtl">
	<style>
	.cdm-report{max-width:1180px;color:#183735}
	.cdm-report form,.cdm-report section{background:white;border:1px solid #dfe6e5;padding:16px;margin:12px 0;border-radius:10px}
	.cdm-report form{display:flex;flex-wrap:wrap;gap:12px;align-items:center}
	.cdm-report section{overflow:auto;max-height:440px}
	.cdm-report table{border-collapse:collapse;width:100%;text-align:right}
	.cdm-report td,.cdm-report th{padding:9px;border-bottom:1px solid #edf1f0;white-space:nowrap}
	.cdm-report th{position:sticky;top:-16px;background:#eff6f4}
	.cdm-report .plots{display:flex;gap:12px;flex-wrap:wrap}
	.cdm-report .plots section{flex:1 1 330px}
	.cdm-report .bars{display:flex;direction:ltr;align-items:flex-end;gap:4px;min-height:145px}
	.cdm-report .bars span{flex:1;text-align:center;min-width:32px;font-size:11px}
	.cdm-report .bars i{display:block;border-radius:4px 4px 0 0;margin:4px auto;max-width:42px}
	</style>
	<h1>گزارش چیدمون</h1>
	<form method="get"><input type="hidden" name="page" value="cdm-reports">
	<?php foreach (['from'=>$start,'to'=>$end] as $key=>$date) { ?>
	<label><?= $key==='from'?'از':'تا' ?> <input required type="date" name="<?= esc_attr($key) ?>" min="<?= esc_attr(current_datetime()->modify('-29 days')->format('Y-m-d')) ?>" max="<?= esc_attr(current_datetime()->format('Y-m-d')) ?>" value="<?= esc_attr($date->format('Y-m-d')) ?>"></label>
	<?php } ?>
	<button class="button button-primary">نمایش گزارش</button><a class="button" href="<?= esc_url($export) ?>">دانلود اکسل</a></form>
	<p>مقایسه با دوره هم‌طول قبلی است. خط تیره یعنی داده کافی نداریم. روز جاری و روز شروع ثبت ممکن است ناقص باشند.</p>
	<div class="plots">
	<?php
	$rows=array_slice($tables['روزانه'],1);
	foreach ([1=>'بازدید روزانه',2=>'کلیک خرید روزانه'] as $col=>$name) {
		$peak=max(1,max(array_map('intval',array_column($rows,$col))));
		echo '<section><h2>'.esc_html($name).'</h2><div class="bars">';
		foreach ($rows as $row) {
			$height=(int)$row[$col]?max(2,round(110*(int)$row[$col]/$peak)):0;
			echo '<span title="'.esc_attr($row[0]).'">'.esc_html($row[$col]).'<i style="height:'.$height.'px;background:'.($col===1?'#147565':'#b45323').'"></i>'.esc_html(substr($row[0],5)).'</span>';
		}
		echo '</div></section>';
	}
	?>
	</div>
	<p>نرخ کلیک صفحه از تقسیم کلیک خرید همان محصول در صفحه خودش بر بازدیدهای همان صفحه از زمان شروع ثبت جزئیات به دست می‌آید. کلیک تکراری هم شمرده می‌شود. فقط عبارت‌های مجاز نمایش داده می‌شوند.</p>
	<?php foreach ($tables as $title=>$rows) {
		echo '<section><h2>'.esc_html($title).'</h2>';
		if (count($rows)===1) { echo '<p>داده‌ای ثبت نشده است.</p></section>'; continue; }
		echo '<table>';
		foreach ($rows as $i=>$row) {
			$tag=$i?'td':'th';
			echo '<tr>';
			foreach ($row as $value) echo "<$tag>".esc_html($value)."</$tag>";
			echo '</tr>';
		}
		echo '</table></section>';
	}
	echo '</div>';
}

function cdm_workbook($file,$tables) {
	$zip=new ZipArchive();
	if (true!==$zip->open($file,ZipArchive::CREATE|ZipArchive::OVERWRITE)) return false;
	$ns='http://schemas.openxmlformats.org/';
	$rel=$ns.'officeDocument/2006/relationships';
	$sheet=$ns.'spreadsheetml/2006/main';
	$mime='application/vnd.openxmlformats-officedocument.spreadsheetml.';
	$types='<Types xmlns="'.$ns.'package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="'.$mime.'sheet.main+xml"/>';
	$links='<Relationships xmlns="'.$ns.'package/2006/relationships">';
	$zip->addFromString('_rels/.rels',$links.'<Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
	$book='<workbook xmlns="'.$sheet.'" xmlns:r="'.$rel.'"><sheets>';
	$xml=static fn($s)=>htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/','',(string)$s),ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
	$i=0;
	foreach ($tables as $name=>$rows) {
		$i++;
		$path='worksheets/sheet'.$i.'.xml';
		$types.='<Override PartName="/xl/'.$path.'" ContentType="'.$mime.'worksheet+xml"/>';
		$links.='<Relationship Id="rId'.$i.'" Type="'.$rel.'/worksheet" Target="'.$path.'"/>';
		$book.='<sheet name="'.$xml($name).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
		$body='<worksheet xmlns="'.$sheet.'"><sheetViews><sheetView workbookViewId="0" rightToLeft="1"/></sheetViews><cols><col min="1" max="6" width="28" customWidth="1"/></cols><sheetData>';
		foreach ($rows as $row) {
			$body.='<row>';
			foreach ($row as $v) $body.=is_int($v)?'<c><v>'.$v.'</v></c>':'<c t="inlineStr"><is><t>'.$xml($v).'</t></is></c>';
			$body.='</row>';
		}
		$zip->addFromString('xl/'.$path,$body.'</sheetData></worksheet>');
	}
	$zip->addFromString('[Content_Types].xml',$types.'</Types>');
	$zip->addFromString('xl/_rels/workbook.xml.rels',$links.'</Relationships>');
	$zip->addFromString('xl/workbook.xml',$book.'</sheets></workbook>');
	return $zip->close();
}

add_action('admin_post_cdm_xlsx',static function(){
	if (!current_user_can('manage_options')) wp_die('دسترسی ندارید.');
	check_admin_referer('cdm_xlsx');
	[$start,$end]=cdm_period();
	require_once ABSPATH.'wp-admin/includes/file.php';
	$file=wp_tempnam('cdm.xlsx');
	if (!$file || !cdm_workbook($file,cdm_report_data($start,$end))) wp_die('ساخت فایل ممکن نشد.');
	nocache_headers();
	header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
	header('Content-Disposition: attachment; filename="chidemoon-'.$start->format('Ymd').'-'.$end->format('Ymd').'.xlsx"');
	readfile($file);
	unlink($file);
});
