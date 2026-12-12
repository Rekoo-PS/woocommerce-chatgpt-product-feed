<?php
// Standalone contract tests with a local WooCommerce double. No network or WP database.
define('ABSPATH',__DIR__);
$options=['woocommerce_currency'=>'EUR','woocommerce_default_country'=>'DE:BE','blogname'=>'Example Shop'];
function add_action(...$args){}
function register_deactivation_hook(...$args){}
function is_admin(){return false;}
function get_option($name,$default=false){return $GLOBALS['options'][$name] ?? $default;}
function update_option($name,$value,...$unused){$GLOBALS['options'][$name]=$value;}
function __($s,$domain){return $s;}
function wp_generate_uuid4(){return bin2hex(random_bytes(12));}
function wp_next_scheduled(...$args){return true;}
function get_post_field($field,$id){return '';}
function wp_http_validate_url($url){return filter_var($url,FILTER_VALIDATE_URL);}
function wp_get_attachment_url($id){return $id ? "https://example.org/$id.jpg":false;}
function wc_get_price_decimals(){return 2;}
function wc_get_product($id){return $GLOBALS['products'][$id] ?? false;}
function wp_strip_all_tags($s,...$args){return strip_tags($s);}
function strip_shortcodes($s){return $s;}
function taxonomy_exists($s){return false;}
function wc_attribute_label($key,$base){return $key;}
class Item {
    public $price=10,$stock='instock',$description='<p>Photo print</p>',$visibility='visible',$image=11,$status='publish';
    function __construct(public $id,public $type='simple'){}
    function get_id(){return $this->id;}
    function get_parent_id(){return 2;}
    function is_type($type){return in_array($this->type,(array)$type);}
    function get_name(){return 'Photo';}
    function get_image_id(){return $this->image;}
    function get_permalink(){return 'https://example.org/item/'.$this->id;}
    function get_status(){return $this->status;}
    function get_catalog_visibility(){return $this->visibility;}
    function get_description(){return $this->description;}
    public $short='';
    function get_short_description(){return $this->short;}
    function get_regular_price($mode){return $mode==='edit'?$this->price:1;}
    function get_stock_status(){return $this->stock;}
    function is_on_sale(){return false;}
    function get_attributes(){return ['Size'=>'10x15'];}
}
require __DIR__.'/../arkan-gpt-products/arkan-gpt-products.php';
use function Arkan\GPT\{settings,rebuild,current_snapshot,dirty};
$products=[1=>new Item(1),2=>new Item(2,'variable'),3=>new Item(3,'variation'),4=>new Item(4,'variation')];
function check($result,$label){
    if (!$result) throw new Exception($label);
    echo "PASS $label\n";
}
function build(){
    rebuild();
    $snap=get_option('agpt_snapshot');
    if (!current_snapshot($snap)) throw new Exception('Missing snapshot');
    $raw=gzdecode(base64_decode($snap['data']));
    return $raw===''?[]:array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),explode("\n",trim($raw)));
}
check(settings()['country']==='DE' && settings()['markets']==='DE' && settings()['brand']==='Example Shop' && settings()['seller']==='Example Shop','Defaults come from the current WooCommerce store');
$options['agpt_settings']=['seller'=>'Custom Shop','country'=>'AT','markets'=>'AT,DE'];
check(settings()['seller']==='Custom Shop' && settings()['country']==='AT' && settings()['markets']==='AT,DE','Saved settings take priority on upgrade');
check(!settings()['enabled'] && build()===[],'Private by default and no automatic approvals');
$options['agpt_item_1']=['title'=>'صورة','description'=>"First\nline"];
check(build()===[],'Overrides do not grant approval');
$options['agpt_review']=[1=>'approved',3=>'approved',4=>'excluded'];
$r=build();
check(array_column($r,'item_id')===['wc-1','wc-3'],'Individual approvals only');
check($r[0]['price']==='10.00 EUR' && $r[0]['title']==='صورة' && $r[0]['description']==='First line','Retail price, UTF-8 and JSONL');
check($r[1]['group_id']==='wc-2' && $r[1]['variant_dict']['Size']==='10x15','Variation grouping');
$products[1]->price=16;
$products[1]->stock='outofstock';
$r=build();
check($r[0]['price']==='16.00 EUR' && $r[0]['availability']==='out_of_stock','Price and stock refresh');
$options['agpt_settings']=['skip'=>true];
check(count(build())===1,'Stock filter');
$products[2]->visibility='hidden';
check(build()===[],'Hidden parent blocks variation');
$products[2]->visibility='visible';
$products[2]->description=$products[3]->description='';
$r=build();
check(count($r)===1 && $r[0]['description']==='Photo','Variation falls back to the name alone');
$products[2]->short='Short text';
$products[3]->description='<p>&nbsp;</p>';
check(build()[0]['description']==='Short text','Empty markup does not hide a short description');
$products[2]->description='Parent text';
check(build()[0]['description']==='Parent text','Parent description precedes short description');
$options['agpt_item_3']=['description'=>'Print'];
check(build()[0]['description']==='Print','Custom description takes priority');
$products[1]->description='<p> </p>';
unset($options['agpt_item_1']['description']);
[$simple,$errors]=Arkan\GPT\inspect_item($products[1],['skip'=>false]+settings(),$options['agpt_item_1']);
check(!$errors && $simple['description']==='صورة' && $simple['description']===$simple['title'],'Exact Arabic feed name without added text');
$options['agpt_review'][3]='excluded';
dirty();
check(!current_snapshot($options['agpt_snapshot']) && build()===[],'Revoke blocks stale file and removes item');
check(count($options['agpt_history'])<=10,'History bounded');

