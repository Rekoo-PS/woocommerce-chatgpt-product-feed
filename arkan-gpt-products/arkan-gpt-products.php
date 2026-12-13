<?php
/**
 * Plugin Name: ChatGPT Product Feed for WooCommerce
 * Description: Review WooCommerce products and publish a manually approved ChatGPT catalog.
 * Version: 1.1.1
 * Plugin URI: https://github.com/Rekoo-PS/woocommerce-chatgpt-product-feed
 * Author: Arkan Studio
 * Author URI: https://arkan-studio.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 * Text Domain: arkan-gpt-products
 * Domain Path: /languages
 */
namespace Arkan\GPT;
defined('ABSPATH') || exit;

const SLUG = 'arkan-gpt-products';
const FILE_NAME = 'chatgpt-products.jsonl.gz';
const JOB = 'agpt_rebuild';
const DAILY = 'agpt_daily';
function settings() {
    $store = plain(get_option('blogname',''));
    $country = strtoupper(explode(':',(string)get_option('woocommerce_default_country',''))[0]);
    return get_option('agpt_settings', []) + [
        'enabled'=>false, 'skip'=>false, 'brand'=>$store,
        'seller'=>$store, 'country'=>$country, 'markets'=>$country
    ];
}
function endpoint() { return home_url('/'.FILE_NAME, 'https'); }
function plain($text) {
    return trim(preg_replace('/\s+/u',' ',html_entity_decode(wp_strip_all_tags(strip_shortcodes((string)$text),true), ENT_QUOTES | ENT_HTML5,'UTF-8')));
}
function rows($records) {
    $data = '';
    foreach ($records as $record) {
        $data .= json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    }
    $bytes = gzencode($data,6);
    if ($bytes === false) throw new \RuntimeException('gzip');
    return $bytes;
}
function inspect_item($product,$cfg,$custom) {
    $id = $product->get_id();
    $variation = $product->is_type('variation');
    $base = $variation ? wc_get_product($product->get_parent_id()) : $product;
    $errors = [];
    if (!$base || !$product->is_type(['simple','variation']) || ($variation && !$base->is_type('variable'))) {
        return [[],[__('Unsupported product type or missing parent.', 'arkan-gpt-products')]];
    }
    if ($base->get_status('edit') !== 'publish' || $product->get_status('edit') !== 'publish'
        || $base->get_catalog_visibility('edit') === 'hidden' || get_post_field('post_password',$base->get_id()) !== '') {
        $errors[] = __('Hidden, unpublished or password protected.', 'arkan-gpt-products');
    }
    $title = plain(($custom['title'] ?? '') ?: $product->get_name('edit'));
    $desc = $title;
    foreach ([$custom['description'] ?? '', $product->get_description('edit'),
        $variation ? $base->get_description('edit') : '', $base->get_short_description('edit')] as $candidate) {
        $value = plain($candidate);
        if ($value !== '') {
            $desc = $value;
            break;
        }
    }
    $image = ($custom['image'] ?? '') ?: wp_get_attachment_url($product->get_image_id('edit') ?: $base->get_image_id('edit'));
    $link = $product->get_permalink();
    if (!$title) $errors[] = __('Missing title.', 'arkan-gpt-products');
    if (!$image || !wp_http_validate_url($image)) $errors[] = __('Missing or invalid image URL.', 'arkan-gpt-products');
    if (!$link || !wp_http_validate_url($link)) $errors[] = __('Invalid product link.', 'arkan-gpt-products');
    $stock = ['instock'=>'in_stock','outofstock'=>'out_of_stock','onbackorder'=>'backorder'][$product->get_stock_status('edit')] ?? 'unknown';
    if ($cfg['skip'] && $stock==='out_of_stock') $errors[] = __('Out of stock.', 'arkan-gpt-products');
    // Raw regular price bypasses role-based wholesale price filters.
    $regular = $product->get_regular_price('edit');
    $currency = get_option('woocommerce_currency');
    $money = static fn($value)=>number_format((float)$value,wc_get_price_decimals(),'.','').' '.$currency;
    if (!is_numeric($regular) || $regular<=0) $errors[] = __('Missing regular price.', 'arkan-gpt-products');
    $record = [
        'item_id'=>'wc-'.$id,'title'=>$title,'description'=>$desc,'url'=>$link,
        'brand'=>($custom['brand'] ?? '') ?: $cfg['brand'],'seller_name'=>$cfg['seller'],
        'image_url'=>$image,'price'=>$money($regular),'availability'=>$stock,
        'store_country'=>$cfg['country'],'target_countries'=>explode(',',$cfg['markets'])
    ];
    if ($product->is_on_sale('edit') && (float)$product->get_sale_price('edit')>0) {
        $record['sale_price']=$money($product->get_sale_price('edit'));
    }
    if ($variation) {
        $attrs=[];
        foreach ($product->get_attributes('edit') as $key=>$value) {
            if ((string)$value==='') {
                $errors[]=__('Choose a specific value for each variation attribute.', 'arkan-gpt-products');
                continue;
            }
            $term=taxonomy_exists($key) ? get_term_by('slug',$value,$key) : null;
            $attrs[wc_attribute_label($key,$base)] = (string)($term ? $term->name : $value);
        }
        if (!$attrs) $errors[]=__('Missing variation attributes.', 'arkan-gpt-products');
        $record += ['group_id'=>'wc-'.$base->get_id(),'listing_has_variations'=>true,'variant_dict'=>(object)$attrs];
    }
    return [$record,array_unique($errors)];
}
function approved_records(&$issues) {
    $cfg=settings();
    $issues=[];
    foreach (get_option('agpt_review',[]) as $id=>$state) {
        if ($state!=='approved') continue;
        $p=wc_get_product($id);
        if (!$p) { $issues[$id]=[__('Product unavailable.', 'arkan-gpt-products')]; continue; }
        [$record,$errors]=inspect_item($p,$cfg,get_option('agpt_item_'.$id,[]));
        if ($errors) { $issues[$id]=$errors; continue; }
        yield $record;
    }
}
function dirty(...$unused) {
    update_option('agpt_revision',wp_generate_uuid4(),false);
    if (!wp_next_scheduled(JOB)) wp_schedule_single_event(time()+45,JOB);
}
function rebuild() {
    if (!function_exists('wc_get_product')) return;
    $rev=get_option('agpt_revision','initial');
    $history=get_option('agpt_history',[]);
    try {
        $records=iterator_to_array(approved_records($issues));
        $payload=base64_encode(rows($records));
        $entry=['time'=>time(),'count'=>count($records),'issues'=>$issues,'error'=>false];
        if ($rev!==get_option('agpt_revision','initial')) return;
        update_option('agpt_snapshot',['revision'=>$rev,'data'=>$payload]+$entry,false);
    } catch (\Throwable $e) {
        $entry=['time'=>time(),'count'=>0,'issues'=>[],'error'=>true];
        error_log('ChatGPT Product Feed for WooCommerce: '.$e->getMessage());
    }
    array_unshift($history,$entry);
    update_option('agpt_history',array_slice($history,0,10),false);
}
function current_snapshot($snapshot) {
    return $snapshot && $snapshot['revision']===get_option('agpt_revision','initial');
}
function deliver($snapshot) {
    nocache_headers();
    if (!current_snapshot($snapshot)) {
        status_header(503); header('Retry-After: 90'); exit;
    }
    status_header(200);
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="'.FILE_NAME.'"');
    if ($_SERVER['REQUEST_METHOD']!=='HEAD') echo base64_decode($snapshot['data']);
    exit;
}
add_action('init',function(){
    load_plugin_textdomain(SLUG,false,dirname(plugin_basename(__FILE__)).'/languages');
    if (!wp_next_scheduled(DAILY)) wp_schedule_event(time()+300,'daily',DAILY);
    if (wp_parse_url($_SERVER['REQUEST_URI'] ?? '',PHP_URL_PATH) !== wp_parse_url(endpoint(),PHP_URL_PATH)) return;
    if (!settings()['enabled'] || !function_exists('wc_get_product') || !in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) {
        nocache_headers(); status_header(404); exit;
    }
    deliver(get_option('agpt_snapshot'));
},20);
add_action(JOB,__NAMESPACE__.'\rebuild');
add_action(DAILY,__NAMESPACE__.'\rebuild');
foreach (['woocommerce_new_product','woocommerce_update_product','woocommerce_update_product_variation',
    'woocommerce_product_set_stock','woocommerce_variation_set_stock','woocommerce_product_set_stock_status',
    'woocommerce_variation_set_stock_status','save_post_product','save_post_product_variation',
    'woocommerce_product_object_updated_props','update_option_woocommerce_currency',
    'woocommerce_product_set_visibility','trashed_post','untrashed_post'] as $hook) {
    add_action($hook,__NAMESPACE__.'\dirty');
}
add_action('before_delete_post',function($id){
    if (in_array(get_post_type($id),['product','product_variation','attachment'],true)) dirty();
});
register_deactivation_hook(__FILE__,function(){
    wp_clear_scheduled_hook(JOB);
    wp_clear_scheduled_hook(DAILY);
    delete_option('agpt_snapshot');
});
if (is_admin()) require __DIR__.'/admin.php';

