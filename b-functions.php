<?php
//חלונית תזכורות לסוכן (footer.php): משימות פתוחות שלו שתאריך התזכורת שלהן הגיע (היום או לפני).
//קופצת מלמטה בצד פעם ביום (או כשנוספה תזכורת), לחיצה סוגרת - rivka.js
function task_reminders_popup()
{
    global $wpdb;
    if (!is_user_logged_in() || !is_agent() || get_option('boutique_tasks_reminder_columns') != 1) {
        return;
    }
    $agent_id = intval(get_id_by_user());
    if (!$agent_id) {
        return;
    }
    $tasks = get_data_table("tasks", array(
        array("filter_table" => "tasks", "filter_field" => "agent_id", "filter_value" => $agent_id),
        array("filter_field" => "status_id", "filter_type" => "!=", "filter_value" => "1"),
        array("filter_type" => "filter", "filter_field" => "",
            "filter_value" => "({$wpdb->prefix}tasks.sending_reminder IS NOT NULL AND {$wpdb->prefix}tasks.sending_reminder <= CURDATE())"),
    ));
    if (empty($tasks)) {
        return;
    }
    $ids = array_map(function ($task) { return intval($task->id); }, $tasks);
    ?>
    <div class="task-reminder-popup" data-key="<?= esc_attr(date('Y-m-d') . ':' . implode(',', $ids)) ?>" title="לחיצה לסגירה">
        <div class="task-reminder-title bold dark-green font-18">תזכורת<?= count($tasks) > 1 ? ' ל-' . count($tasks) . ' משימות' : ' למשימה' ?></div>
        <?php foreach ($tasks as $task) { ?>
            <a class="task-reminder-item not-link" href="<?= esc_url(get_site_url() . '/single?subject=tasks&action=edit&id=' . intval($task->id)) ?>">
                <span class="bold"><?= esc_html($task->subject_text) ?></span>
                <?php if (!empty($task->client_name)) { ?><span> - <?= esc_html($task->client_name) ?></span><?php } ?>
                <?php if (!empty($task->target_date)) { ?><span class="task-reminder-date">יעד: <?= date('d/m/Y', strtotime($task->target_date)) ?></span><?php } ?>
            </a>
        <?php } ?>
    </div>
    <?php
}

function get_side_menu()
{
    $subject =isset($_GET) && isset($_GET["subject"]) ? $_GET["subject"] : "home";

    //פריטי התפריט: ראשיים, ולכל אחד הפריטים שמתחתיו (חדש / ששולמו) שהמשתמש רשאי לראות
    $menu = wp_get_nav_menu_object( get_nav_menu_locations()[ 'main_menu' ] );
    $menuitems = wp_get_nav_menu_items( $menu->term_id, array( 'order' => 'DESC' ) );
    $parents = array();
    foreach ($menuitems as $item) {
        $name = trim($item->description);
        //פריט משנה (חדש / ששולמו) שייך לטבלה של הפריט הראשי - השם נלקח ממנו, כדי שטעות בתיאור של פריט המשנה לא תשבור את הקישור
        if ($item->menu_item_parent) {
            if (!isset($parents[$item->menu_item_parent])) continue;
            $name = $parents[$item->menu_item_parent]["name"];
        }
        if(is_agent() && ($name=="agents" || $name=="suppliers" || $name=="collection"||$name=="lists") ||
            is_supplier() && $name !="collection")continue;
        $url = $item->url."?subject=".$name;
        if (!$item->menu_item_parent) {
            $parents[$item->ID] = array("name" => $name, "title" => $item->title, "url" => $url, "children" => array());
        }
        else if (isset($parents[$item->menu_item_parent]) && (is_manager() || is_agent() && ($name=="orders" || $name=="clients") || is_supplier() && $name=="collection")) {
            $is_new = $name != "collection";
            $parents[$item->menu_item_parent]["children"][] = array("title" => $item->title, "is_new" => $is_new,
                "url" => $url . ($is_new ? "&action=new" : "&payed=true"));
        }
    } ?>
<div id="sidebar-menu" class="part-10">
    <ul class="menu flex-display direction-column" role="navigation">
        <?php foreach ($parents as $parent) { ?>
            <li class="menu-item <?= $subject == $parent["name"] ? 'selected' : '' ?> <?= $parent["children"] ? 'has-children' : '' ?>">
                <div class="menu-row">
                    <?php echo get_svg($parent["name"]) ?>
                    <a class="not-link menu-link" href="<?= esc_url($parent["url"]) ?>"><?= esc_html($parent["title"]) ?></a>
                </div>
                <?php if ($parent["children"]) { ?>
                    <ul class="sub-menu font-15">
                        <?php foreach ($parent["children"] as $child) { ?>
                            <li><a class="not-link" href="<?= esc_url($child["url"]) ?>"><?= $child["is_new"] ? '+ ' : '' ?><?= esc_html($child["title"]) ?></a></li>
                        <?php } ?>
                    </ul>
                <?php } ?>
            </li>
        <?php } ?>
    </ul>
</div>
<?php }
function option_if_set($set,$option){
    return  (isset($set[$option]) ? "$option='".$set[$option]."'" : "" );
}

add_action('wp_ajax_get_list_ajax', 'get_list_ajax');
function get_list_ajax(){
    //write_log ("get_list_ajax " .json_encode($_POST));
    $selector = $_POST['selector'] ?? null;
    $table_name = $_POST['table_name'];
    $selected_value = isset($_POST['selected_value'])?trim($_POST['selected_value']):null;
    $filter="";
    if(isset($_POST['filter'])){
        $filter = $_POST['filter'];
    }
   $options=$table=$result=$checkboxes=null;
    $format =  isset($_POST["format"])? $_POST["format"] :"options";
    switch ($format) {
        case  'table':
            //write_log ("table_display ");
            $table = lists_table_rows($table_name);
            $page_info = BOUTIQUE_LISTS[$table_name];
            $options = array();
            $options["title"] = $page_info["title"];
            $options["single"] = $page_info["single"];
            //write_log ("rows " . $table);
            break;
        case 'array':
            $result = get_list($table_name, $filter, true);
            break;
        case 'options':
            $options = build_select_options($table_name, $selected_value, array("filter" => $filter));
            //write_log ("options" . $options);
            break;
        case "checkboxes"://כרגע שימושים רק בבחירת מוצרים במבצע
            if($selected_value) {
                $value = $selected_value;
                $value = stripslashes($value);
                $value = trim($value, '"');
                $array = json_decode($value, true);
                $selected_value = array_map('intval', (array)$array);
            }
            $checkboxes = build_checkboxes($table_name, $selected_value, array("filter" => $filter,"selector"=>$selector));
            break;
    }
    echo json_encode (array("options" => $options ,"tableData"=>$table,
        "array"=>$result,"tableName"=>$table_name,"checkboxes"=>$checkboxes,"selector"=>$selector));
    die();
}

function lists_table_rows($list_name)
{
    $fields_list = BOUTIQUE_LISTS[$list_name];
    //write_log("build_table_rows list name " .$list_name);
    /*$list = get_list($list_name,'',true);*/
    $result = get_data_table($list_name);
    //write_log("result " .json_encode( $result));

    $html = get_archive_table($list_name,$result,array("class_table"=>"list-table"));
    //write_log("html ".$html);
    return $html;

   // write_log("list " .json_encode($list));
    $column_name =  $fields_list["columns"][0]["field_name"];
    $rows = '<thead>
            <tr class="tr-head gold">
                <th class="no-sort td-action"></th>
                <th class="no-sort td-action"></th>
                <th data-column-name ="'.$column_name.'">'.$fields_list["single"].'</th>';
    foreach (array_slice($fields_list["columns"],1) as $column) {
        $dataOptions="";
        if(isset($column["options"])) {
            $dataOptions = htmlspecialchars(json_encode($column["options"]),ENT_QUOTES,'UTF-8');
        }
        $rows .= '<th data-column-name ="'.$column["field_name"].'" data-column-type ="'.$column["widget"].'" 
                        data-table ="'.$column["join_table"].'" data-column-options="'.$dataOptions.'">'
            .$column['label'].'</th>';
    }
    $rows .= '</tr></thead>';
    foreach ($list as $key=>$row) {
        $rows .= get_tr_data ($list_name, $row, $key, array("type"=>"list"));
        continue;

        $rows .= "<tr data-id='{$row->id}'>";
        $rows .= '<td class="td-action"><a class="has-tooltip" data-tooltip="עדכון ' . $fields_list['single'] . '" data-bs-toggle="modal" href="#edit-list" role="button" data-action="edit"> 
                        <svg class="edit-row" xmlns="http://www.w3.org/2000/svg" width="24" height="23" viewBox="0 0 24 23" fill="none">
                            <path d="M7 16.3041L11.413 16.2898L21.045 7.14726C21.423 6.78501 21.631 6.30393 21.631 5.79218C21.631 5.28043 21.423 4.79934 21.045 4.43709L19.459 2.91717C18.703 2.19267 17.384 2.19651 16.634 2.9143L7 12.0587V16.3041ZM18.045 4.27226L19.634 5.7893L18.037 7.30538L16.451 5.78643L18.045 4.27226ZM9 12.858L15.03 7.13384L16.616 8.65376L10.587 14.376L9 14.3808V12.858Z" fill="#E2B252"/>
                            <path d="M5 20.125H19C20.103 20.125 21 19.2654 21 18.2083V9.9015L19 11.8182V18.2083H8.158C8.132 18.2083 8.105 18.2179 8.079 18.2179C8.046 18.2179 8.013 18.2093 7.979 18.2083H5V4.79167H11.847L13.847 2.875H5C3.897 2.875 3 3.73462 3 4.79167V18.2083C3 19.2654 3.897 20.125 5 20.125Z" fill="#E2B252"/>
                        </svg></a>
                  </td>';
        $rows .='<td class="td-action"><a data-bs-toggle="modal" class="has-tooltip"  data-tooltip="מחיקת ' . $fields_list['single'] . '" href="#bout-massage" role="button" data-action="remove">
                    <svg class="remove-row"  xmlns="http://www.w3.org/2000/svg" width="25" height="24" viewBox="0 0 25 24" fill="none">
                    <path d="M4.16663 7H20.8333M10.4166 11V17M14.5833 11V17M5.20829 7L6.24996 19C6.24996 19.5304 6.46945 20.0391 6.86015 20.4142C7.25085 20.7893 7.78076 21 8.33329 21H16.6666C17.2192 21 17.7491 20.7893 18.1398 20.4142C18.5305 20.0391 18.75 19.5304 18.75 19L19.7916 7M9.37496 7V4C9.37496 3.73478 9.48471 3.48043 9.68006 3.29289C9.87541 3.10536 10.1404 3 10.4166 3H14.5833C14.8596 3 15.1245 3.10536 15.3199 3.29289C15.5152 3.48043 15.625 3.73478 15.625 4V7" stroke="#E2B252" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg></a>
                </td>';

        foreach ($fields_list["columns"] as $column) {
            $field = $column["field_name"];

            if (isset($column['join_value'])) {
                $field = $column['join_value'];
                $column_value = $row->$field;
            }
            else if($column["options"] ?? false) {
                $field_id = $row->$field;
                $results = array_filter($column["options"], function ($option) use ($field_id) {
                    return $option["value"] == $field_id;
                });
                if (count($results) > 0) {
                    $column_value = array_pop($results)["text"];
                }
            }
            else if($column["widget"]=="date"){
                if($row->$field)$column_value = date('d/m/Y', strtotime($row->$field));
            }
            else{
                $column_value = $row->$field;
            }

            $rows .= "<td>{$column_value}</td>";
        }
        //?subject=' . $list_name . '&action=edit&id=' . $row->id . '
        $rows .= '</tr>';
    }
    //write_log("rows " .$rows);
    return $rows;
}

function get_column_value($column,$row,$field,$list,$key,$is_readonly=false)
{
    if($column["field_name"] == "return_certificate"){
        $column["widget"] = "status";
    }
    $column_value = "";
    switch ($column["widget"]) {
        case "select":
            if (isset($column["options"])) {
                $field_id = $row->$field;
                $results = array_filter($column["options"], function ($option) use ($field_id) {
                    return $option["value"] == $field_id;
                });
                if (count($results) > 0) {
                    $column_value = array_pop($results)["text"];
                }
            } else {
                $column_value = $row->$field;
            }
            break;
        case "radio":
            if(!empty($row->$field)) {
                $column_value = '<div class="flex-display align-center" style="color: ' . $column["values"][$row->$field]["color"] . '"><div class="dot" style="background-color: ' . $column["values"][$row->$field]["color"] . '"></div>&nbsp;' . $column["values"][$row->$field]["label"] . '</div>';
            }
            break;
        case "status":
            $current_option = $column["values"][$row->$field] ?? null;
            if(!empty($current_option)) {
                $column_value = '<span class="pointer ellipse ' . $current_option["class"] . '">' . $current_option["label"] . '</span>';
            }
            break;
        case "date":
            if ($row->$field) {
                $timestamp = strtotime($row->$field); // המרת התאריך לאטימות זמן
                $column_value = date('d/m/Y', $timestamp);
            }
            break;
        case "datetime-local":
            if ($row->$field) {
                $timestamp = strtotime($row->$field); // המרת התאריך לאטימות זמן
                $column_value = date('d/m/Y H:i', $timestamp);
            }
            break;
        case "file":
            if ($row->$field) {
                $column_value = '<a href="' . wp_get_attachment_url($row->$field) . '" target="_blank">' . basename(get_attached_file($row->$field)) . '</a>';
            }
            break;
        case "image":
            if ($row->$field) {
                $column_value = wp_get_attachment_image($row->$field, 'full');
            }
            break;
        case "hidden":
            if ($row->$field){
                $column_value =isset($column["create_input"])? $row->$field : "<span class='hidden'>{$row->$field}</span>" ;
            }
            break;
        default:
            if (isset($column["type"]) && $column["type"] == "user") {

                $column_value = empty($row->$field) ? '' : (get_userdata($row->$field) ? get_userdata($row->$field)->display_name:"");
            } else {
                $column_value = isset($column['list_name']) && isset($list[$row->$field]) ? $list[$row->$field] : $row->$field;
                if (!empty($column_value) && isset($column["sign"]) && !isset($column["create_input"])) {
                    $column_value .= " {$column["sign"]}";
                }
            }
            break;
    }

    if(isset($column["create_input"])) {
        $type =  isset($column["widget"]) && $column["widget"]== "hidden" ?'hidden':
            (isset($column["widget"]) && $column["widget"]== "date"? 'date':'text');
        $readonly = $is_readonly || (isset($row->bonus) && $row->bonus == "promo") || (isset($column["widget"]) && $column["widget"]== "readonly")?' readonly ':'';

        $value = $column_value ?? '';

        if ($column['widget'] == 'toggle') {//בודדים או ארגזים
            if($field =="order_individual"){
                //write_log ('count in order '.json_encode ( $row->count));
                $readonly =$is_readonly || !$row->individually || empty($row->count) || $row->bonus == "promo" ? ' readonly ' :'';//אם לאפשר בחירת בודדים
                $value =!empty($row->count)? $value: 0; //ברירת מחדל תמיד ארגזים אלא אם כן כבר מוזמן ובחרו
            }
            $column_value = "<div class='status-options flex-display font-15'>";
            if(isset($column["values"])){
                $column_value .= "<input type='hidden' id='' name='rows[{$key}][{$field}]' value='{$value}'>";
                foreach ($column["values"] as $key=>$option) {
                    $column_value .= "<span data-value='{$key}' class='{$readonly} pointer ellipse " . ($value != null && $value == $key ? "" : "un-value ") . $option["class"] . "'>               
                                    ".$option["label"].(isset($row->units_in_box)&& $option["label"]=="ארגזים" ?"<span style='margin-right: 2px;font-size: 9px'>({$row->units_in_box})</span>":"")."           
                                </span>";
                }
            }
            $column_value .= "</div>";
        }
        else {//
            $column_value =  "<span class='hidden'>{$value}</span>";
            if($column['widget'] == 'select') {

            }
            else {
                if ($column['widget'] == 'number') {
                    $column_value .= "<div class='plus-number-minus flex-display'><span class='minus bold font-25 pointer {$readonly}'>-</span>";
                }

                $display_date = "";
                if ($column["widget"] == "date" && !empty($value)) {
                    $date = DateTime::createFromFormat('d/m/Y', $value);
                    $value = $date ? $date->format('Y-m-d') : '';
                    $display_date = $date ? $date->format('d/m/Y') : '';
                }

                if ($column["widget"] == "date") {
                    //תאריך בתבנית ישראלית: תיבת טקסט (dd/mm/yyyy) להקלדה + אייקון לוח שנה שפותח את הבחירה של הדפדפן.
                    //הערך שנשמר (Y-m-d) בשדה התאריך הנסתר - שדה התאריך של הדפדפן מוצג לפי שפת הדפדפן (mm/dd/yyyy)
                    $column_value .= "<div class='il-date'>
                        <input type='search' class='il-date-text' value='{$display_date}' placeholder='dd/mm/yyyy' inputmode='numeric' maxlength='10' autocomplete='off' data-lpignore='true' data-1p-ignore='true' data-form-type='other' {$readonly}/>
                        <span class='il-date-icon pointer {$readonly}' title='בחירת תאריך'>
                            <svg xmlns='http://www.w3.org/2000/svg' width='18' height='18' viewBox='0 0 24 24' fill='none'><rect x='3' y='5' width='18' height='16' rx='2' class='stroke-background-gold' stroke-width='2'/><path d='M3 10H21M8 3V7M16 3V7' class='stroke-background-gold' stroke-width='2' stroke-linecap='round'/></svg>
                        </span>
                        <input type='date' class='il-date-native {$field}' name='rows[{$key}][{$field}]' value='{$value}' tabindex='-1' {$readonly}/>
                    </div>";
                }
                else {
                    $column_value .= "<input type='{$type}' class='{$field}' name='rows[{$key}][{$field}]' value='{$value}' {$readonly}" .
                        (isset($column['un_apostrophe']) && isset($column['sign']) ? "data-a-sign='" . $column['sign'] . "'" : "") . "/>";
                }

                if ($column['widget'] == 'number') {
                    $column_value .= "<span class='plus bold font-25 pointer {$readonly}'>+</span></div>";
                }
                $random = str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
                if(isset($column['temp_id']) && empty($value)){//
                    $column_value .= "<span class='hidden temp'>temp_{$random}</span><input type='hidden' class='temp' name='rows[{$key}][temp_id]' value='temp_{$random}'/>";
                }
            }
        }
    }

    return $column_value;

}

add_action('wp_ajax_on_order_confirmation', 'on_order_confirmation');
function on_order_confirmation()
{
    global $wpdb;
    $order_id = intval($_POST['order_id'] ?? 0);
    $order = $order_id ? (get_data_table("orders",array(array("filter_field" => "id", "filter_value" => $order_id)))[0] ?? null) : null;
    if (!$order) {
        wp_send_json(['status' => 'failed', "message" => "ההזמנה לא נמצאה"]);
    }
    //אישור חוזר היה שולח שוב את הזמנות הרכש לכל הספקים
    if (!empty($order->done)) {
        wp_send_json(['status' => 'failed', "message" => "ההזמנה כבר אושרה"]);
    }

    //הרשאה: מנהל וסוכן מאשרים הזמנה (ספק לא). לקוח שחורג מהאובליגו - רק מנהל
    if (!is_manager() && !is_agent()) {
        wp_send_json(['status' => 'failed', "message" => "אין לך הרשאה לאשר הזמנה"]);
    }
    if (!is_manager() && is_client_over_obligo($order->client_id)) {
        wp_send_json(['status' => 'failed', "message" => "הלקוח חורג מהאובליגו - ההזמנה צריכה אישור מנהל"]);
    }

    $query = "UPDATE " . $wpdb->prefix . "orders SET done = 1, user_confirms = " . get_current_user_id() . "
              WHERE id = " . $order_id;
    run_query ($query);//זה עובד טוב פשוט חבל כל הזמן שיאשר ויפריע לבדיקות!!!!

    $client_name = $order->client_name;
    //שם קובץ בלי תווים שאסורים בשמות קבצים
    $file_client_name = str_replace(['/', '\\', '"', ':', '*', '?', '<', '>', '|'], '', $client_name);
    $sent = array();
    $failed = array();

    $attr=["report_title"=>"הזמנה", "subject"=>"orders","export"=>"single","order_id"=>$order_id,
        "send_mail"=>true,"client_id"=>$order->client_id];

    //למנהל ולסוכן שפתח את ההזמנה
    $file = create_pdf($attr);
    if (!empty($file)) {
        $body = build_email_layout("אישור הזמנה", "שלום,",
            '<div style="font-size:15px; line-height:1.7; color:#444444; margin-bottom:20px;">הזמנה מס. ' . $order_id . ' של הלקוח <strong>' . esc_html($client_name) . '</strong> אושרה. קובץ ההזמנה מצורף.</div>' .
            order_email_details(array(
                "תאריך הזמנה" => date('d/m/Y H:i', strtotime($order->order_date)),
                "לתשלום" => "₪ " . number_format(floatval(str_replace(',', '', (string)($order->for_payment ?: $order->total))), 2),
                "אושרה על ידי" => get_user_display_name(),
            )));
        $subject = "אישור הזמנה מס. " . $order_id . " - " . $client_name;
        $attachments = ["הזמנה " . $order_id . " - " . $file_client_name . ".pdf" => $file];

        if (send_mail(get_option('admin_email'), $subject, $body, $attachments)) {
            $sent[] = "המנהל";
        } else {
            $failed[] = "המנהל";
        }

        $agent_email = get_order_agent_email($order->user_opens);
        if ($agent_email) {
            if (send_mail($agent_email, $subject, $body, $attachments)) {
                $sent[] = "הסוכן";
            } else {
                $failed[] = "הסוכן";
            }
        }
        if (file_exists($file)) {
            unlink($file);
        }
    } else {
        $failed[] = "המנהל והסוכן (יצירת הקובץ נכשלה)";
    }

    //לכל ספק - הזמנת רכש רק עם המוצרים שלו
    $query = "SELECT s.* FROM {$wpdb->prefix}order_products  as op
              JOIN {$wpdb->prefix}products as p ON p.id = op.product_id
              JOIN {$wpdb->prefix}suppliers as s ON p.supplier_id = s.id
              WHERE op.order_id = " . $order_id .
        " GROUP BY s.id";

    $suppliers = run_query($query);
    $no_email = array();
    foreach ($suppliers as $supplier) {
        //רק מיילים תקינים - שדה ריק לא נכנס לרשימת הנמענים
        $to = array_values(array_filter(array_map('trim', [(string)$supplier->email, (string)$supplier->email2, (string)$supplier->email3, (string)$supplier->email4]), 'is_email'));
        if (empty($to)) {
            $no_email[] = $supplier->name;
            continue;
        }
        $attr["supplier_id"] = $supplier->id;
        $file = create_pdf($attr);
        if (empty($file)) {
            $failed[] = $supplier->name;
            continue;
        }
        $body = build_email_layout("הזמנת רכש", "לכבוד " . esc_html($supplier->name) . ",",
            '<div style="font-size:15px; line-height:1.7; color:#444444; margin-bottom:28px;">מצורפת הזמנת רכש מס. ' . $order_id . ' לאספקה ללקוח <strong>' . esc_html($client_name) . '</strong>.<br>לשאלות ולבירורים אפשר להשיב למייל זה.</div>');
        if (send_mail($to, "הזמנת רכש מס. " . $order_id . " - בוטיק כשר", $body, ["הזמנת רכש " . $order_id . ".pdf" => $file])) {
            $sent[] = $supplier->name;
        } else {
            $failed[] = $supplier->name;
        }
        if (file_exists($file)) {
            unlink($file);
        }
    }

    //הודעה מדויקת - למי נשלח, מה נכשל ולמי אין מייל
    $message = "ההזמנה אושרה!";
    if ($sent) {
        $message .= "<br>נשלח מייל ל: " . esc_html(implode(", ", $sent));
    }
    if ($failed) {
        $message .= "<br>השליחה נכשלה ל: " . esc_html(implode(", ", $failed));
    }
    if ($no_email) {
        $message .= "<br>אין מייל לספק: " . esc_html(implode(", ", $no_email));
    }
    wp_send_json([
        'status' => 'success',
        "message" => $message
    ]);
}

//האם החוב של הלקוח (חשבוניות שלא שולמו ומועד התשלום שלהן עבר) גבוה מהאובליגו - אותו חישוב כמו בטופס ההזמנה
function is_client_over_obligo($client_id)
{
    $debts = 0;
    foreach (get_obligation_client_id(intval($client_id)) as $row) {
        $debts += floatval($row->obligation);
    }
    $client = get_data_table("clients", array(array("filter_field" => "id", "filter_value" => intval($client_id))))[0] ?? null;
    return $client && $debts > floatval($client->obligo);
}

//המייל של הסוכן שפתח את ההזמנה - מרשומת הסוכן (מייל משותף נשמר רק שם), ואם אין - מהיוזר.
//ריק אם אין סוכן או שהמייל הוא של המנהל (המנהל כבר מקבל את המייל)
function get_order_agent_email($user_id)
{
    global $wpdb;
    $user_id = intval($user_id);
    if (!$user_id) {
        return "";
    }
    $agent = $wpdb->get_row($wpdb->prepare("SELECT email, user_id FROM {$wpdb->prefix}agents WHERE user_id = %d LIMIT 1", $user_id));
    return get_agent_email($agent ?: (object)array("email" => "", "user_id" => $user_id));
}

//המייל של סוכן (רשומה מטבלת agents) - מהרשומה (מייל משותף נשמר רק שם), ואם אין - מהיוזר שלו.
//ריק אם אין מייל או שהמייל הוא של המנהל (המנהל מקבל את המיילים בנפרד)
function get_agent_email($agent)
{
    $email = trim((string)($agent->email ?? ""));
    if (!is_email($email) && !empty($agent->user_id)) {
        $user = get_userdata(intval($agent->user_id));
        $email = $user ? $user->user_email : "";
    }
    if (!is_email((string)$email) || is_admin_email($email)) {
        return "";
    }
    return $email;
}

//טבלת משימות למייל (inline style): נושא, לקוח, פירוט, תאריך יעד וכפתור למעבר למשימה במערכת
//(מייל המשימות של הבוקר - send_agents_tasks_mail, ומייל משימה חדשה - send_new_task_mail)
function tasks_mail_table($title, $tasks, $color = "#1A7870")
{
    $cell = 'padding:8px 10px; border-bottom:1px solid #EFE6D2;';
    $html = '<div style="font-size:16px; font-weight:700; color:' . $color . '; margin:18px 0 8px 0;">' . esc_html($title)
        . ' <span style="font-size:13px; font-weight:400; color:#8A8A8A;">(' . (count($tasks) == 1 ? "משימה אחת" : count($tasks) . " משימות") . ')</span></div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px; color:#1A1A1A; text-align:right; border:1px solid #EFE6D2; border-radius:8px; border-collapse:separate; margin-bottom:8px;">'
        . '<tr style="background-color:#FAF7F0;"><th style="' . $cell . '">נושא</th><th style="' . $cell . '">לקוח</th><th style="' . $cell . '">פירוט</th>'
        . '<th style="' . $cell . ' text-align:center;">תאריך יעד</th><th style="' . $cell . '"></th></tr>';
    foreach ($tasks as $n => $task) {
        $url = get_site_url() . '/single?subject=tasks&action=edit&id=' . intval($task->id);
        $html .= '<tr' . ($n % 2 ? ' style="background-color:#FCFBF8;"' : '') . '>'
            . '<td style="' . $cell . ' font-weight:700;">' . esc_html($task->subject_text) . '</td>'
            . '<td style="' . $cell . '">' . esc_html($task->client_name) . '</td>'
            . '<td style="' . $cell . '">' . nl2br(esc_html($task->details)) . '</td>'
            . '<td style="' . $cell . ' text-align:center; white-space:nowrap;">' . (!empty($task->target_date) ? date('d/m/Y', strtotime($task->target_date)) : '') . '</td>'
            . '<td style="' . $cell . ' text-align:center; white-space:nowrap;"><a href="' . esc_url($url) . '" style="display:inline-block; padding:5px 12px; background-color:' . $color . '; color:#ffffff; border-radius:6px; text-decoration:none; font-size:13px;">למשימה</a></td>'
            . '</tr>';
    }
    return $html . '</table>';
}

//מייל לסוכן כשנוצרת בשבילו משימה חדשה או כשמעבירים אליו משימה קיימת (save_single_data, אחרי שהשמירה הצליחה).
//נשלח גם כשהמייל של הסוכן הוא של המנהל (בניגוד ל-get_agent_email). בלי סוכן או בלי מייל תקין - לא נשלח
function send_new_task_mail($task_id, $is_reassign = false)
{
    $task = get_data_table("tasks", array(array("filter_field" => "id", "filter_value" => intval($task_id))))[0] ?? null;
    if (!$task || empty($task->agent_id)) {
        return false;
    }
    $agent = get_data_table("agents", array(array("filter_field" => "id", "filter_value" => intval($task->agent_id))))[0] ?? null;
    if (!$agent) {
        return false;
    }
    $email = trim((string)($agent->email ?? ""));
    if (!is_email($email) && !empty($agent->user_id)) {
        $user = get_userdata(intval($agent->user_id));
        $email = $user ? $user->user_email : "";
    }
    if (!is_email((string)$email)) {
        return false;
    }
    $title = $is_reassign ? "הועברה אליך משימה" : "משימה חדשה בשבילך";
    $content = tasks_mail_table($title, array($task))
        . '<div style="font-size:13px; line-height:1.7; color:#8A8A8A; margin:8px 0 28px 0;">לפרטי המשימה ולעדכון המצב שלה - הכפתור "למשימה".</div>';
    $body = build_email_layout($title, "שלום " . esc_html($agent->name) . ",", $content);
    $ok = send_mail($email, $title . " - " . $task->subject_text, $body);
    if (!$ok) {
        write_log("send_new_task_mail failed: task {$task_id}, {$email}");
    }
    return $ok;
}

//טבלת פרטים קצרה לגוף המייל. $rows: תווית => ערך
function order_email_details($rows)
{
    $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#FAF7F0; border:1px solid #EFE6D2; border-radius:12px; margin-bottom:28px;">';
    foreach ($rows as $label => $value) {
        $html .= '<tr><td style="padding:8px 20px; font-size:14px; color:#6B6B6B; width:40%;">' . esc_html($label) . '</td><td style="padding:8px 20px; font-size:14px; color:#1A1A1A; font-weight:700;">' . esc_html($value) . '</td></tr>';
    }
    return $html . '</table>';
}

function get_favorite_products($client_id)
{
    global  $wpdb;
    $query = "SELECT p.* FROM ".$wpdb->prefix."order_products op
                JOIN ".$wpdb->prefix."products p ON p.id = op.product_id
                WHERE order_id 
              IN (SELECT id FROM ".$wpdb->prefix."orders WHERE client_id = ".$client_id." 
               ORDER BY order_date DESC
                )
            GROUP BY p.id";//LIMIT 3
    //write_log("query ".$query);
    $products = run_query ($query);
    return $products;
    //write_log("favorite: ".json_encode($products));
}
/*function update_client_price_modal() {
    ?>
<form class="modal fade site_form" id="update_client_price"  tabindex='-1' role="dialog" data-success='getTableAjaxData' data-failed='show_error_messages'>
    <input type="hidden" name="form_func" value="save_single_data" />
    <input type="hidden" name="table_name" value="products_clients" />
    <input type="hidden" name="product_id" value="" />
    <input type="hidden" name="id" value="" />
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title grow" >מחיר מיחוד ללקוח מסוים</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="סגור">
                    </button>
                </div>
                <div class="modal-body border-dark-gray padding-20 flex-display direction-column margin-20">
                    <span class="input-label flex-display align-center">
                        <label class="bold" for="client_id">לקוח:</label>
                        <select id="client_id" name="client_id"  class=" font-17 grow">
                            <?php echo build_select_options ("clients");?>
                        </select>
                    </span>
                    <span class="input-label flex-display align-center">
                        <label class="bold" for="client_price">מחיר:</label>
                        <input type="text" id="client_price" name="client_price"  data-a-sign="₪"/>
                    </span>
                </div>
                <div class="modal-footer">
                    <button type="post" class="save background-gold bold font-18">שמור</button>
                    <button type="button" data-bs-dismiss="modal" class="cancel button background-white gold bold font-18">בטל</button>

                </div>
            </div>
        </div>
</form>
<?php
}*/
function edit_list_modal(){
    ?>
    <form class="modal fade site_form" id="edit-list"  tabindex='-1' role="dialog" data-success='getTableAjaxData' data-failed='show_error_messages'>
        <input type="hidden" name="form_func" value="save_single_data" />
        <input type="hidden" name="table_name" value="" />
        <input type="hidden" name="id" value="" />
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title grow"></h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="סגור">
                    </button>
                </div>
                <div class="modal-body border-dark-gray padding-20 flex-display direction-column margin-20">

                </div>
                <div class="modal-footer">
                    <button type="post" class="save background-gold bold font-18">שמור</button>
                    <button type="button" data-bs-dismiss="modal" class="cancel button background-white gold bold font-18">בטל</button>

                </div>
            </div>
        </div>
    </form>

    <?php
}
function payment_modal(){
    ?>

    <form class="modal fade site_form" id="payment_modal" data-success="updateRowSuccess"  tabindex='-1' role="dialog">
        <input type="hidden" name="form_func" value="save_single_data">
        <input type="hidden" name="id" value="">
        <input type="hidden" name="table_name" value="collection">
        <div class="modal-dialog" role="document">

            <div class="modal-content">
                <div class="modal-header flex-display">
                    <h3 class="modal-title grow" >תשלום חשבונית מס.<span class="bill-num"></span></h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="סגור">
                    </button>
                </div>
                <div class="modal-body">
                    <div class="modal-body border-dark-gray padding-20 flex-display direction-column margin-20">
                        <span class="input-label flex-display align-center">
                            <label class="bold" for="payment_date">תאריך תשלום:</label>
                            <input type="date" name="payment_date" value="">
                        </span>
                        <span class="input-label flex-display align-center">
                            <label class="bold" for="payment_type">אופן תשלום:</label>
                            <select id="payment_type" name="payment_type"  class=" font-17 grow">
                                <?php echo build_select_options("collection",null,array("filter"=>null,"options"=>true,"field_name"=>"payment_type")) ?>
                            </select>
                        </span>
                        <span class="input-label flex-display align-center">
                            <label class="bold" for="check_number">מס. צ'ק:</label>
                            <input type="text" name="check_number" value="">
                        </span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="ok background-gold bold font-18">אישור</button>
                    <button type="button" class="background-white gold" data-bs-dismiss="modal">ביטול</button>

                </div>
            </div>
        </div>
    </form>
<?php
}
function upload_file($field_name)
{
    //צריך לשמור את הקובץ שהגיע ואם לא הגיע קובץ לכאורה צריך למחוק את הקובץ ואת הקישור להזמנה למשל
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    if (!empty($_FILES) && $_FILES["file_".$field_name]["size"] > 0) {
        $file_id = media_handle_upload("file_".$field_name, 0);
        return $file_id;
    }

    return null;
}
function get_field($table_name, $field_name)
{
    if (array_key_exists($table_name, BOUTIQUE_LISTS)) {
        $page_info = BOUTIQUE_LISTS[$table_name]["columns"];
    }
    else if (array_key_exists($table_name, BOUTIQUE_TABLES)) {
        $page_info = BOUTIQUE_TABLES[$table_name]["columns"];
    }

    $field = array_filter($page_info, function ($field_row) use ($field_name) {
        return isset($field_row["field_name"]) && $field_row["field_name"] == $field_name;
    });
    return count($field) > 0 ? array_pop($field) : null;
}
function is_needed_apostrophe($widget,$un_apostrophe,$save_as_text)
{
    if($un_apostrophe)return "";
    $widgets = array("text","date","datetime-local","textarea","email");
    if(in_array($widget, $widgets) || $save_as_text){
        return "'";
    }
    return "";
}

//טופס מבצע מחיר לפי כמות (סוג 4): המחיר הרגיל לבקבוק והכמות בארגז של המוצר שנבחר
add_action('wp_ajax_get_product_price', 'get_product_price');
function get_product_price()
{
    global $wpdb;
    $product_id = intval($_POST["product_id"] ?? 0);
    $product = $product_id ? $wpdb->get_row($wpdb->prepare(
        "SELECT price, units_in_box FROM {$wpdb->prefix}products WHERE id = %d", $product_id)) : null;
    wp_send_json(array(
        "price" => $product ? (float)$product->price : null,
        "units_in_box" => $product ? intval($product->units_in_box) : 0,
    ));
}

add_action('wp_ajax_get_client_details', 'get_client_details');
function get_client_details($client_id)
{
    $client_id = intval(isset($_POST["client_id"]) ? $_POST["client_id"] : $client_id);
    //בלי לקוח (למשל משימה בלי לקוח) - אין חוב ואין סניפים, ולא שולחים שאילתה עם client_id ריק
    if (!$client_id) {
        $res = array("debts" => 0, "obligo" => 0, "branches" => "");
        if (isset($_POST["client_id"])) {
            wp_send_json($res);
        }
        return $res;
    }
    //צריך להביא את כל החשבוניות של הלקוח ולחשב את הסכום הכולל
    //ולהביא את כל החשבוניות שהלקוח שילם , ולחשב , אם סכום החשבוניות פחות סכום כל התשלומים קטן מהאובליגו = החוב שמותר ללקוח


    //לצורך חישוב תאריך - צריך להביא את כל החשבוניות של הלקוח שעדיין לא שולמו ותאריך התשלום שלהן כבר עבר
    //אם יש חשבונית כזו , להודיע על איחור בתשלום

    $result = get_obligation_client_id($client_id);
    $obligo = 0;
    foreach ($result as $row){
        $obligo+=$row->obligation;
    }

    $client = get_data_table("clients", array(array("filter_field" => "id", "filter_value" => $client_id)))[0] ?? null;

    //$branches = get_data_table("clients_branches", array(array("filter_field" => "main_client_id", "filter_value" => $client_id)));
    $options = build_select_options("clients_branches",($_POST["selected_value"]??null), array("filter"=>" main_client_id = ".$client_id));

    $res = array("debts" => $obligo,
        "obligo" => $client->obligo ?? 0,
        //"late_payment" =>
        "branches"=>$options);
    if(isset($_POST["client_id"])) {
        wp_send_json($res);
    }
    return $res;
}

function get_obligation_client_id($client_id)
{
    $filters = array();
    $filters[]=array("filter_field" => "client_id", "filter_value" => $client_id);
    $filters[]=array("filter_field" => "payment_date", "filter_type" => "null");
    //CURDATE ולא NOW - חשבונית שמועד התשלום שלה היום עוד לא באיחור (כמו בדוח החיוב)
    $filters[]=array("filter_field" => "payment_until", "filter_type" => "date", "filter_ratio" => "<","filter_value"=>"CURDATE()");
    //רק חשבוניות חיוב - כמו בדוח החיוב ובחובות הפתוחים בעמוד הבית. זיכוי אי אפשר לסמן כמנוצל, ולכן אין לו מקום בחישוב החוב
    $filters[]=array("filter_field" => "doc_type", "filter_value" => "1");
    $result = get_data_table("collection", $filters);
    //write_log("eres ".json_encode($result));
    return $result;
}

add_action('wp_ajax_sent_to_manager', 'sent_to_manager');
function sent_to_manager()
{
    $order_id = intval($_POST["id"] ?? 0);
    $order = $order_id ? (get_data_table("orders",array(array("filter_field" => "id", "filter_value"=>$order_id)))[0] ?? null) : null;
    if (!$order) {
        wp_send_json(['status' => 'failed', 'message' => "ההזמנה לא נמצאה, יש לשמור את ההזמנה לפני שליחה לאישור מנהל"]);
    }
    if (!empty($order->done)) {
        wp_send_json(['status' => 'failed', 'message' => "ההזמנה כבר אושרה"]);
    }

    $client = get_client_details($order->client_id);
    $debts = floatval($client["debts"]);
    $obligo = floatval($client["obligo"]);
    $money = function ($value) {
        return "₪ " . number_format(floatval(str_replace(',', '', (string)$value)), 2);
    };
    //הקישור לפי האתר הנוכחי (גם בסביבת הבדיקות)
    $url = home_url("/single/?subject=orders&action=edit&id=" . $order_id);

    $body = build_email_layout("בקשה לאישור הזמנה", "שלום,",
        '<div style="font-size:15px; line-height:1.7; color:#444444; margin-bottom:20px;">' . esc_html(get_user_display_name()) .
        ' ביקש/ה לאשר את הזמנה מס. ' . $order_id . ' ללקוח <strong>' . esc_html($order->client_name) . '</strong>, שהחוב שלו חורג מהאובליגו. קובץ ההזמנה מצורף.</div>' .
        order_email_details(array(
            "חוב שמועד התשלום שלו עבר" => $money($debts),
            "אובליגו (תקרת חוב)" => $money($obligo),
            "חריגה" => $money(max(0, $debts - $obligo)),
            "סכום ההזמנה" => $money($order->for_payment ?: $order->total),
        )) .
        '<div style="text-align:center; margin-bottom:28px;"><a href="' . esc_url($url) . '" style="display:inline-block; background-color:#C9A24B; color:#FFFFFF; font-size:16px; font-weight:700; text-decoration:none; padding:12px 32px; border-radius:50px;">לצפייה ואישור ההזמנה</a></div>');

    $file = create_pdf(["subject"=>"orders","export"=>"single","order_id"=>$order_id,"send_mail"=>true,"client_id"=>$order->client_id]);
    $file_client_name = str_replace(['/', '\\', '"', ':', '*', '?', '<', '>', '|'], '', $order->client_name);
    $attachments = !empty($file) ? ["הזמנה " . $order_id . " - " . $file_client_name . ".pdf" => $file] : array();

    $ok = send_mail(get_option('admin_email'), "בקשה לאישור הזמנה מס. " . $order_id . " - " . $order->client_name, $body, $attachments);
    if (!empty($file) && file_exists($file)) {
        unlink($file);
    }
    if (!$ok) {
        wp_send_json(['status' => 'failed', 'message' => "שליחת הבקשה למנהל נכשלה, יש לנסות שוב"]);
    }
    wp_send_json(['status' => 'success', 'message' => "הבקשה לאישור נשלחה למנהל"]);
}

function get_payment_until($payment_term_id,$date)
{
    $lastDayOfMonth = date('Y-m-t', strtotime($date));

    switch ($payment_term_id) {
        case 2://שוטף+60"
            $newDate = date('Y-m-d', strtotime($lastDayOfMonth . ' +60 days'));
            break;
        case 3://שוטף+90"
            $newDate = date('Y-m-d', strtotime($lastDayOfMonth . ' +90 days'));
            break;
        case  1: //מזומן
        default:
            $newDate =$date;
    }
    return $newDate;
}

//לפני מחיקת לקוח: כמה חשבוניות יש לו בגביה - כדי לשאול בחלון המחיקה אם למחוק גם אותן
add_action('wp_ajax_client_collection_count', 'client_collection_count');
function client_collection_count()
{
    if (!is_manager()) {
        wp_send_json(array("count" => 0));
    }
    global $wpdb;
    $count = intval($wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}collection WHERE client_id = %d",
        intval($_POST["client_id"] ?? 0)
    )));
    wp_send_json(array("count" => $count));
}

add_action('wp_ajax_checking_duplicates', 'checking_duplicates');
function checking_duplicates()
{
    $client = get_data_table("clients", array(
            array("filter_field" => "id", "filter_value" => $_POST["client_id"],"filter_type"=>"!="),
            array("filter_field" => "BnNumber", "filter_value" => $_POST["BnNumber"])
    ));

    if(count($client)>0){
        wp_send_json([
            'status' => 'failed',
            'message' => 'קיים לקוח עם מספר ח_פ כזה',
            'dupple' => true
        ]);
    }
    else{
        wp_send_json(['status' => 'success','msg' => ""]);
    }
}

//הסינון והמיון של עמוד ארכיב - משותף לעמוד עצמו ולהדפסה/לייצוא שלו, כדי שיודפס בדיוק מה שמוצג בעמוד.
//$params - הפרמטרים של העמוד (subject, ו-id של לקוח בהזמנות/משימות של לקוח, payed בחשבוניות ששולמו)
function get_archive_filters($table_name, $params)
{
    global $wpdb;
    $filters = array();
    $orderby = null;
    $add_text = null;
    $client_id = null;
    $blocked = null;

    //הזמנות/משימות של לקוח מסוים (מהכפתור בטבלת הלקוחות: archive?subject=orders&id=...)
    if (($table_name == "orders" || $table_name == "tasks") && !empty($params["id"])) {
        $client_id = intval($params["id"]);
        $client = run_query("SELECT name, blocked FROM {$wpdb->prefix}clients WHERE id = " . $client_id)[0] ?? null;
        $add_text = " של " . ($client->name ?? "");
        $blocked = $client->blocked ?? null;
        $filters[] = array("filter_field" => "client_id", "filter_value" => $client_id);
    }
    if ($table_name == "collection") {
        if (isset($params["payed"])) {
            $filters[] = array("filter_field" => "payment_date", "filter_type" => "not_null");
            $add_text = " ששולמו";
        } else {
            $filters[] = array("filter_field" => "payment_date", "filter_type" => "null");
        }
        if (is_supplier()) {
            $filters[] = array("filter_field" => "supplier_id", "filter_value" => get_id_by_user());
        }
    }

    if (is_agent()) {
        $agent_id = get_id_by_user();
        if ($table_name == "clients") {
            $filters[] = array("filter_field" => "agent_id", "filter_value" => $agent_id);
        }
        if ($table_name == "tasks") {
            $filters[] = array("filter_table" => "tasks", "filter_field" => "agent_id", "filter_value" => $agent_id);
        }
        if ($table_name == "orders") {
            //ההזמנות של הלקוחות שלו, וגם הזמנות שהוא פתח ללקוח של סוכן אחר
            $filters[] = array("filter_type" => "filter", "filter_field" => "",
                "filter_value" => "({$wpdb->prefix}clients.agent_id = " . intval($agent_id) . " OR {$wpdb->prefix}orders.user_opens = " . get_current_user_id() . ")");
        }
        if ($table_name == "collection") {
            $filters[] = array("filter_table" => "clients", "filter_field" => "agent_id", "filter_value" => $agent_id);
        }
    }

    if ($table_name == "orders") {
        //ברירת מחדל: ההזמנות החדשות למעלה
        $orderby = array("{$wpdb->prefix}orders.order_date" => "DESC", "{$wpdb->prefix}orders.id" => "DESC");
    }

    //הדפסה/ייצוא כשבעמוד יש סינון או חיפוש (נעשים בדפדפן): ה-JS שולח את השורות שמוצגות (ids), לפי הסדר שבעמוד.
    //בנוסף לסינונים שלמעלה - כך אי אפשר לקבל דרך ids שורות שאין הרשאה לראות. ids ריק - שום שורה לא מוצגת
    if (isset($params["ids"])) {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(",", (string)$params["ids"])))));
        if (empty($ids)) {
            $filters[] = array("filter_type" => "filter", "filter_field" => "", "filter_value" => "1 = 0");
        } else {
            $id_column = "{$wpdb->prefix}{$table_name}.id";
            $filters[] = array("filter_type" => "filter", "filter_field" => "", "filter_value" => "{$id_column} IN (" . implode(",", $ids) . ")");
            $orderby = array("FIELD({$id_column}, " . implode(",", $ids) . ")" => "");
        }
    }

    return array("filters" => $filters, "orderby" => $orderby, "add_text" => $add_text, "client_id" => $client_id, "blocked" => $blocked);
}

//הפרמטרים של עמוד הארכיב שצריך להעביר לקישורי ההדפסה והייצוא (בלי subject, שכבר בקישור)
function get_archive_export_params()
{
    $params = array();
    if (!empty($_GET["id"])) {
        $params["id"] = intval($_GET["id"]);
    }
    if (isset($_GET["payed"])) {
        $params["payed"] = 1;
    }
    return $params ? "&" . http_build_query($params) : "";
}

//האם להציג עמודה בהדפסה/בייצוא. ב-PDF - רק העמודות שמוצגות בטבלה בעמוד (בלי hide_in_table), באקסל - כל העמודות
function is_export_column($column, $file_type, $exist_client_filter, $exist_agent_filter)
{
    $label = $column["label"] ?? $column["th_label"] ?? null;
    if (!isset($column['field_name']) || $label === null) {
        return false;
    }
    if ($file_type == "pdf" && (isset($column["hide_in_pdf"]) || isset($column["hide_in_table"]) || $column["widget"] == "image")) {
        return false;
    }
    if ($column['field_name'] == "client_id" && $exist_client_filter) {
        return false;
    }
    //כמו בטבלה: לסוכן אין עמודת סוכן, וגם כשהרשימה כבר מסוננת לפי סוכן
    if ($column['field_name'] == "agent_id" && ($exist_agent_filter || is_agent())) {
        return false;
    }
    //לספק - בלי עמודת ספק (הוא רואה רק את החשבוניות שלו)
    if ($column['field_name'] == "supplier_id" && is_supplier()) {
        return false;
    }
    return true;
}

//שם השדה בשורה מ-get_data_table - כמו בטבלה בעמוד (get_tr_data)
function get_export_field($column)
{
    if (isset($column['join_table']) && !isset($column['type'])) {
        return substr($column['join_table'], 0, -1) . (isset($column['join_value']) ? "_" . $column['join_value'] : '');
    }
    return $column["field_name"];
}

function get_data_to_export($table_name, $file_type, $filters, $orderby = null)
{
    $page_info = BOUTIQUE_TABLES[$table_name];
    $list = get_data_table($table_name, $filters, $orderby);
    $exist_client_filter = !empty(array_filter($filters, function($filter) {
        return isset($filter['filter_field']) && $filter['filter_field'] === 'client_id';
    }));
    $exist_agent_filter = !empty(array_filter($filters, function($filter) {
        return isset($filter['filter_field']) && str_contains($filter['filter_field'], "agent_id");
    }));

    $columns = array_merge($page_info["more_columns_in_table"] ?? array(), $page_info["columns"]);
    $columns = array_values(array_filter($columns, function ($column) use ($file_type, $exist_client_filter, $exist_agent_filter) {
        return is_export_column($column, $file_type, $exist_client_filter, $exist_agent_filter);
    }));

    //הכותרות הן מפתחות במערך - לכותרת שחוזרת (למשל כמה עמודות "דוא"ל" בספקים) מוסיפים רווח בסוף,
    //אחרת הכותרות מתאחדות והערכים בשורות זזים מתחת לכותרות הלא נכונות
    $headers = array();
    foreach ($columns as $column) {
        $label = $column["label"] ?? $column["th_label"];
        while (isset($headers[$label])) {
            $label .= " ";
        }
        $headers[$label] = get_column_type($column["widget"]);
    }

    $data = array();
    foreach ($list as $item) {
        $row = array();
        foreach ($columns as $column) {
            $row[] = get_value($column, $item, get_export_field($column));
        }
        $data[] = $row;
    }

    return array("headers" => $headers, "data" => $data);
}

function  get_column_type($widget)
{
    switch ($widget){
        case "number":
            return "integer";
        case "date":
            return "date";
        default:
            return "string";
    }
}

//ערך של תא בהדפסה/בייצוא - טקסט בלבד, כמו מה שמוצג בטבלה בעמוד
function get_value($column,$row,$field)
{
    //שם משתמש לא נשמר בטבלה (not_in_query) - מהיוזר המקושר
    if ($column["field_name"] == "username") {
        $user = !empty($row->user_id) ? get_userdata(intval($row->user_id)) : null;
        return $user ? $user->user_login : "";
    }
    $value = $row->$field ?? null;
    $column_value = "";
    switch ($column["widget"]) {
        case "select":
            if (isset($column["options"])) {
                //רשימה קבועה (למשל בנק, תנאי תשלום) - הטקסט של האפשרות ולא הקוד
                foreach ($column["options"] as $option) {
                    if ($option["value"] == $value) {
                        $column_value = $option["text"];
                        break;
                    }
                }
            } else {
                $column_value = $value;
            }
            break;
        case "date":
        case "datetime-local":
            if ($value) {
                $format = 'd/m/Y';
                if ($column["widget"] == "datetime-local") {
                    $format .= " H:i";
                }
                $column_value = date($format, strtotime($value));
            }
            break;
        default:
            if (isset($column["values"])) {
                //radio / status / toggle, וגם עמודות כמו "החזרה" - התווית של הערך
                $column_value = ($value !== null && $value !== "") ? ($column["values"][$value]["label"] ?? "") : "";
            } else if (isset($column["type"]) && $column["type"] == "user") {
                //מקים / מאשר ההזמנה - שם המשתמש ולא המספר שלו
                $user = !empty($value) ? get_userdata(intval($value)) : null;
                $column_value = $user ? $user->display_name : "";
            } else {
                $column_value = $value;
            }
            break;
    }
    $column_value = (string)$column_value;

    if(isset($column["sign"]) && $column_value!=""){
        $column_value.=" ".$column["sign"];
    }
    return $column_value;
}
add_action('wp_ajax_client_billing_report', 'client_billing_report');

function client_billing_report()
{
    $client_id = intval($_POST["id"] ?? 0);
    $client = $client_id ? (get_data_table("clients",array(array("filter_field" => "id", "filter_value" => $client_id)))[0] ?? null) : null;
    if (!$client) {
        wp_send_json(['status' => 'failed','message' => "הלקוח לא נמצא"]);
    }
    //רק מיילים תקינים - שדה ריק או שגוי לא נכנס לרשימת הנמענים
    $to = array_values(array_filter(array_map('trim', [(string)$client->email, (string)$client->email2]), 'is_email'));
    if (empty($to)) {
        wp_send_json(['status' => 'failed','message' => "לא רשום מייל ללקוח, הדוח לא נשלח"]);
    }

    //create_only_fill - בלי חשבוניות פתוחות לא נוצר קובץ
    $attr=["report_title"=>"דוח חיוב","client_id"=>$client_id,"export"=>"single",
        "packet"=>["billing"],"send_mail"=>true,"create_only_fill"=>true];
    $file = create_pdf($attr);
    if (empty($file)) {
        wp_send_json(['status' => 'failed','message' => "אין ללקוח חשבוניות פתוחות שמועד התשלום שלהן עבר, הדוח לא נשלח"]);
    }
    $body = build_email_layout("דוח חיוב", "לכבוד " . esc_html($client->name) . ",",
        '<div style="font-size:15px; line-height:1.7; color:#444444; margin-bottom:28px;">מצורפות החשבוניות שמועד התשלום שלהן עבר וטרם שולמו.<br>לשאלות ולבירורים אפשר להשיב למייל זה.</div>');
    //שם הקובץ שהלקוח רואה במייל (המפתח במערך)
    $attachment_name = "דוח חיוב - " . str_replace(['/', '\\', '"', ':', '*', '?', '<', '>', '|'], '', $client->name) . ".pdf";
    $ok = send_mail($to ,"דוח חיוב - בוטיק כשר",$body,[$attachment_name => $file]);
    if (file_exists($file)) {
        unlink($file);
    }
    if (!$ok) {
        wp_send_json(['status' => 'failed','message' => "שליחת המייל נכשלה, יש לנסות שוב"]);
    }
    wp_send_json(['status' => 'success','message' => "נשלח דוח חיוב ללקוח ל: " . implode(", ", $to)]);
}

add_action('wp_ajax_get_table_properties', 'get_table_properties');
function get_table_properties()
{
    $table_name = $_POST["table_name"];
    wp_send_json([
        'table_properties' =>  BOUTIQUE_LISTS[$table_name]
    ]);

}
?>