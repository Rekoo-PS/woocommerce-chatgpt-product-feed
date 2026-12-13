<?php
namespace Arkan\GPT;
defined('ABSPATH') || exit;

add_action('admin_menu',function(){
    $page=add_submenu_page('woocommerce','ChatGPT Product Feed for WooCommerce',__('ChatGPT Feed','arkan-gpt-products'),'manage_woocommerce',SLUG,__NAMESPACE__.'\screen');
    add_action('load-'.$page,function(){
        wp_enqueue_style(SLUG,plugins_url('catalog.css',__FILE__),[],'1.1.1');
        wp_enqueue_script(SLUG,plugins_url('catalog.js',__FILE__),[], '1.1.1',true);
    });
},90);
function page_url($args=[]) { return add_query_arg(['page'=>SLUG]+$args,admin_url('admin.php')); }
function field($key,$label,$value,$type='text') {
    echo '<label>'.esc_html($label);
    if ($type==='textarea') echo '<textarea rows="4" name="'.esc_attr($key).'">'.esc_textarea($value).'</textarea>';
    else echo '<input type="'.esc_attr($type).'" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
    echo '</label>';
}
function start_form($op) {
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="agpt_action"><input type="hidden" name="op" value="'.esc_attr($op).'">';
    echo '<input type="hidden" name="agpt_nonce" value="'.esc_attr(wp_create_nonce('agpt_action')).'">';
    wp_referer_field();
}
function button($label,$key='',$val='') {
    echo '<button type="submit" name="'.esc_attr($key).'" value="'.esc_attr($val).'">'.esc_html($label).'</button>';
}
function input($key) {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
}
add_action('admin_post_agpt_action',function(){
    if (!current_user_can('manage_woocommerce')) wp_die(esc_html__('Access denied.', 'arkan-gpt-products'));
    check_admin_referer('agpt_action','agpt_nonce');
    $op=input('op');
    if ($op==='download') deliver(get_option('agpt_snapshot'));
    if ($op==='settings') {
        $cfg=['enabled'=>isset($_POST['enabled']),'skip'=>isset($_POST['skip']),'brand'=>input('brand'),'seller'=>input('seller'),
            'country'=>strtoupper(input('country')),'markets'=>strtoupper(str_replace(' ','',input('markets')))];
        if (!$cfg['seller'] || !$cfg['brand'] || !preg_match('/^[A-Z]{2}$/D',$cfg['country']) || !preg_match('/^[A-Z]{2}(,[A-Z]{2})*$/D',$cfg['markets'])) {
            wp_die(esc_html__('Enter a brand, seller and two-letter country codes.', 'arkan-gpt-products'));
        }
        update_option('agpt_settings',$cfg,false);
    } elseif ($op==='review') {
        $reviews=get_option('agpt_review',[]);
        if (!hash_equals(hash('sha256',serialize($reviews)),input('revision'))) {
            wp_die(esc_html__('Reviews changed in another window. Reload the catalog and try again.', 'arkan-gpt-products'));
        }
        $state=input('state');
        $ids=array_filter(array_map('absint',(array)($_POST['ids'] ?? [])));
        if (!$ids || !in_array($state,['approved','excluded','pending'],true)) wp_die(esc_html__('Select items and a review action.', 'arkan-gpt-products'));
        foreach ($ids as $id) {
            $p=wc_get_product($id);
            if (!$p || !$p->is_type(['simple','variation'])) continue;
            if ($state==='pending') unset($reviews[$id]);
            else $reviews[$id]=$state;
        }
        update_option('agpt_review',$reviews,false);
    } elseif ($op==='edit') {
        $id=absint(input('id'));
        if (!$id || !wc_get_product($id)) wp_die(esc_html__('Product unavailable.', 'arkan-gpt-products'));
        update_option('agpt_item_'.$id,['title'=>input('title'),'description'=>sanitize_textarea_field(wp_unslash($_POST['description'] ?? '')),
            'image'=>esc_url_raw(input('image'),['https','http']),'brand'=>input('brand')],false);
    } elseif ($op!=='build') return;
    dirty();
    rebuild();
    wp_safe_redirect(add_query_arg('saved',1,wp_get_referer() ?: page_url()));
    exit;
});
function screen() {
    if (!current_user_can('manage_woocommerce') || !function_exists('wc_get_product')) return;
    $cfg=settings();
    $snap=get_option('agpt_snapshot',[]);
    $current=current_snapshot($snap);
    $history=get_option('agpt_history',[]);
    $reviews=get_option('agpt_review',[]);
    $states=['all'=>__('All items','arkan-gpt-products'),'pending'=>__('Pending','arkan-gpt-products'),'approved'=>__('Approved','arkan-gpt-products'),'excluded'=>__('Excluded','arkan-gpt-products')];
    $state=sanitize_key($_GET['review'] ?? 'all');
    if (!isset($states[$state])) $state='all';
    $q=sanitize_text_field(wp_unslash($_GET['q'] ?? ''));
    $cat=absint($_GET['category'] ?? 0);
    $page=max(1,absint($_GET['pg'] ?? 1));
    global $wpdb;
    // Flatten variations without hydrating every product on the site.
    $sql="SELECT p.ID,p.post_parent,p.post_title,m.meta_value sku FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_sku'
        WHERE p.post_type IN ('product','product_variation') AND p.post_status NOT IN ('trash','auto-draft')
        AND (p.post_type='product_variation' OR NOT EXISTS (
        SELECT 1 FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id=r.term_taxonomy_id
        JOIN {$wpdb->terms} x ON x.term_id=t.term_id WHERE r.object_id=p.ID AND t.taxonomy='product_type' AND x.slug<>'simple')) ORDER BY p.ID DESC";
    $items=$wpdb->get_results($sql,OBJECT_K);
    $allowed=$cat ? get_objects_in_term($cat,'product_cat') : [];
    $allowed=is_wp_error($allowed) ? [] : array_flip($allowed);
    $counts=array_fill_keys(array_keys($states),0);
    $ids=[];
    foreach ($items as $id=>$row) {
        if ($cat && !isset($allowed[$row->post_parent ?: $id])) continue;
        if ($q!=='' && stripos($row->post_title.' '.$row->sku.' '.$id,$q)===false) continue;
        $s=$reviews[$id] ?? 'pending';
        $counts['all']++; $counts[$s]++;
        if ($state==='all' || $state===$s) $ids[]=$id;
    }
    $pages=max(1,ceil(count($ids)/20));
    $page=min($page,$pages);
    $base=['review'=>$state,'category'=>$cat,'q'=>$q];
    $visible=array_slice($ids,($page-1)*20,20);
    $date=static fn($ts)=>wp_date('Y-m-d H:i:s',$ts);
    ?>
    <div class="wrap agpt">
    <h1>ChatGPT Product Feed for WooCommerce <small>v1.1.1</small></h1>
    <?php if (isset($_GET['saved'])): ?><div class="notice notice-success"><p><?=esc_html__('Changes saved. Check the feed status below.', 'arkan-gpt-products')?></p></div><?php endif; ?>
    <section class="agpt-top">
      <div><strong><?=esc_html($cfg['enabled'] ? __('Public feed enabled','arkan-gpt-products') : __('Public feed off','arkan-gpt-products'))?></strong>
      <p><?=esc_html($current ? sprintf(__('%1$d exported · %2$d blocked · Built %3$s','arkan-gpt-products'),$snap['count'],count($snap['issues']),$date($snap['time'])) : __('No current file. Rebuild to refresh the preview.', 'arkan-gpt-products'))?></p>
      <input readonly aria-label="<?=esc_attr__('Feed URL','arkan-gpt-products')?>" value="<?=esc_attr(endpoint())?>">
      <button type="button" id="agpt-copy" data-success="<?=esc_attr__('Copied','arkan-gpt-products')?>"><?=esc_html__('Copy URL','arkan-gpt-products')?></button></div>
      <div class="agpt-actions"><?php start_form('build'); button(__('Rebuild file','arkan-gpt-products')); ?></form>
      <?php if ($current): start_form('download'); button(__('Download .gz','arkan-gpt-products')); ?></form><?php endif; ?></div>
    </section>
    <?php if (!empty($history[0]['error'])): ?><p role="alert"><?=esc_html__('Build failed. Check the PHP error log and rebuild.', 'arkan-gpt-products')?></p><?php endif; ?>
    <details class="agpt-box"><summary><?=esc_html__('Feed settings','arkan-gpt-products')?></summary>
    <?php start_form('settings'); ?>
    <div class="agpt-grid"><?php
    field('seller',__('Seller','arkan-gpt-products'),$cfg['seller']);
    field('brand',__('Default brand','arkan-gpt-products'),$cfg['brand']);
    field('country',__('Store country','arkan-gpt-products'),$cfg['country']);
    field('markets',__('Target countries (comma-separated codes)','arkan-gpt-products'),$cfg['markets']);
    ?></div>
    <p><?=esc_html__('Confirm market and currency support in Business Hub before publishing. Use a brand that matches the product page.', 'arkan-gpt-products')?></p>
    <p><label><input type="checkbox" name="skip" <?php checked($cfg['skip']); ?>><?=esc_html__('Exclude out-of-stock items','arkan-gpt-products')?></label></p>
    <p><label><input type="checkbox" name="enabled" <?php checked($cfg['enabled']); ?>><?=esc_html__('Publish the approved feed at the public URL','arkan-gpt-products')?></label></p>
    <?php button(__('Save settings','arkan-gpt-products')); ?></form></details>
    <details class="agpt-box"><summary><?=esc_html__('Build history and blocked items','arkan-gpt-products')?></summary>
    <?php foreach ($history as $log) {
        echo '<p>'.esc_html($date($log['time']).' — '.($log['error'] ? __('Failed','arkan-gpt-products') : sprintf(__('%d exported','arkan-gpt-products'),$log['count']))).'</p>';
        foreach ($log['issues'] as $id=>$messages) echo '<div>'.esc_html('#'.$id.' '.implode(' ',$messages)).'</div>';
    } ?></details>
    <h2><?=esc_html__('Product review','arkan-gpt-products')?></h2>
    <p><?=esc_html__('New products and variations wait for approval. Excluding an item only removes it from this feed. Approved items follow store updates.', 'arkan-gpt-products')?></p>
    <nav><?php foreach ($states as $key=>$label): ?><a <?php if ($state===$key) echo 'aria-current="page"'; ?> href="<?=esc_url(page_url(['review'=>$key]+$base))?>"><?=esc_html($label.' ('.$counts[$key].')')?></a><?php endforeach; ?></nav>
    <form class="agpt-actions" method="get">
    <input type="hidden" name="page" value="<?=esc_attr(SLUG)?>"><input type="hidden" name="review" value="<?=esc_attr($state)?>">
    <input type="search" aria-label="<?=esc_attr__('Search products','arkan-gpt-products')?>" name="q" value="<?=esc_attr($q)?>" placeholder="<?=esc_attr__('Name, SKU or ID','arkan-gpt-products')?>">
    <?php wp_dropdown_categories(['taxonomy'=>'product_cat','name'=>'category','selected'=>$cat,'hide_empty'=>false,'hierarchical'=>true,'show_option_all'=>__('All categories','arkan-gpt-products')]); button(__('Filter','arkan-gpt-products')); ?>
    </form>
    <?php start_form('review'); ?>
    <input type="hidden" name="revision" value="<?=esc_attr(hash('sha256',serialize($reviews)))?>">
    <div class="agpt-actions">
    <?php button(__('Approve selected','arkan-gpt-products'),'state','approved'); button(__('Exclude selected','arkan-gpt-products'),'state','excluded'); button(__('Return to pending','arkan-gpt-products'),'state','pending'); ?>
    </div>
    <div class="agpt-scroll"><table><thead><tr><th><input id="agpt-all" type="checkbox" aria-label="<?=esc_attr__('Select this page','arkan-gpt-products')?>"></th>
    <?php foreach ([__('Product','arkan-gpt-products'),__('Category','arkan-gpt-products'),__('Price / Stock','arkan-gpt-products'),__('Review','arkan-gpt-products'),__('Details','arkan-gpt-products')] as $label) echo '<th>'.esc_html($label).'</th>'; ?>
    </tr></thead><tbody>
    <?php $dialogs=[];
    foreach ($visible as $id):
        $p=wc_get_product($id);
        if (!$p) continue;
        $custom=get_option('agpt_item_'.$id,[]);
        [$record,$errors]=inspect_item($p,$cfg,$custom);
        $s=$reviews[$id] ?? 'pending';
        $dialogs[$id]=[$custom,$record];
        $terms=wc_get_product_category_list($p->get_parent_id() ?: $id);
        ?>
        <tr><td><input type="checkbox" name="ids[]" value="<?=intval($id)?>" aria-label="<?=esc_attr($p->get_name())?>"></td>
        <td><div class="agpt-item"><?=wp_kses_post($p->get_image([56,56]))?><div><strong dir="auto"><?=esc_html($record['title'] ?? $p->get_name())?></strong><br><?=esc_html('#'.$id.' · '.$p->get_sku())?></div></div></td>
        <td><?=wp_kses_post($terms)?></td>
        <td><?=esc_html($record['sale_price'] ?? $record['price'] ?? '—')?><br><?=esc_html(wc_get_product_stock_status_options()[$p->get_stock_status()] ?? $p->get_stock_status())?></td>
        <td><b class="<?=esc_attr($s)?>"><?=esc_html($states[$s])?></b><?php if ($errors) echo '<div class="agpt-error">'.esc_html(implode(' ',$errors)).'</div>'; ?></td>
        <td><button type="button" data-open="item-<?=intval($id)?>"><?=esc_html__('Preview & edit','arkan-gpt-products')?></button></td></tr>
    <?php endforeach; if (!$dialogs) echo '<tr><td colspan="6">'.esc_html__('No items match these filters.', 'arkan-gpt-products').'</td></tr>'; ?>
    </tbody></table></div></form>
    <div class="agpt-actions"><?php
    if ($page>1) echo '<a href="'.esc_url(page_url($base+['pg'=>$page-1])).'">'.esc_html__('Previous','arkan-gpt-products').'</a>';
    echo esc_html(sprintf(__('Page %1$d of %2$d','arkan-gpt-products'),$page,$pages));
    if ($page<$pages) echo '<a href="'.esc_url(page_url($base+['pg'=>$page+1])).'">'.esc_html__('Next','arkan-gpt-products').'</a>';
    ?></div>
    <?php foreach ($dialogs as $id=>[$custom,$record]): ?>
    <dialog id="item-<?=intval($id)?>">
    <button type="button" data-close><?=esc_html__('Close','arkan-gpt-products')?></button>
    <h2><?=esc_html(sprintf(__('Feed preview for #%d','arkan-gpt-products'),$id))?></h2>
    <pre><?=esc_html(wp_json_encode($record,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></pre>
    <p><?=esc_html__('These edits affect this feed only. Clear a field to use the store value. Saving does not approve the item.', 'arkan-gpt-products')?></p>
    <?php start_form('edit'); ?>
    <input type="hidden" name="id" value="<?=intval($id)?>">
    <?php field('title',__('Title','arkan-gpt-products'),$custom['title'] ?? '');
    field('brand',__('Brand','arkan-gpt-products'),$custom['brand'] ?? '');
    field('description',__('Description','arkan-gpt-products'),$custom['description'] ?? '','textarea');
    field('image',__('Direct image URL','arkan-gpt-products'),$custom['image'] ?? '','url');
    button(__('Save feed details','arkan-gpt-products')); ?></form></dialog>
    <?php endforeach; ?></div>
    <?php
}

