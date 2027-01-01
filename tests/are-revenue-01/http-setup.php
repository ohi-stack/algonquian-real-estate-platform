<?php
// Disposable WordPress installation only.
function are_fixture_page($path,$title,$content) {
 $segments=explode('/',$path);$slug=array_pop($segments);$parent=0;
 if($segments){$parent=are_fixture_page(implode('/',$segments),ucwords(implode(' ',$segments)),'Fixture parent');}
 $existing=get_page_by_path($path,OBJECT,'page');
 $post=['post_type'=>'page','post_status'=>'publish','post_name'=>$slug,'post_title'=>$title,'post_content'=>$content,'post_parent'=>$parent];
 if($existing instanceof WP_Post){$post['ID']=$existing->ID;return wp_update_post($post,true);}
 return wp_insert_post($post,true);
}
are_fixture_page('submit-a-property','Submit a Property','[algq_deal_intake_form]');
are_fixture_page('deal-intake-form','Deal Intake Form','<h1>Deal Intake Form</h1><h2>Submit Property Information</h2>');
are_fixture_page('property-services/property-service-request','Submit a Service Request','<h1>Submit a Service Request</h1><p>Existing request information.</p>');
are_fixture_page('property-stewardship-services','Property Stewardship Services','<h1>Senior Property Assistance</h1>');
are_fixture_page('services','Real Estate Services','<h1>Real Estate Services</h1><a href="#service-request">Request Property Support</a>');
are_fixture_page('client-portal','Client Portal','<h1>Platform Governance</h1>');
are_fixture_page('investors/buyer-login','Buyer Login','[algq_buyer_login]');
are_fixture_page('buyers-register','Buyer Registration','[algq_buyer_registration]');
update_option('permalink_structure','/%postname%/');flush_rewrite_rules(false);
update_option('admin_email','staff@example.test');
file_put_contents('/evidence/http-setup.txt',"Synthetic route fixtures prepared.\n");
