<?php

function run_query($query, $type="")
{
    //write_log("qu ".$query);
    global $wpdb, $boutique_query_errors;
   // write_log ('run query '. $query );
    if ($type == "execute") {
        $result = $wpdb->query($query);
    } else {
        $result = $wpdb->get_results($query);
    }
    //שגיאות נאספות כדי ש-save_single_data תדע שהשמירה נכשלה
    if ($wpdb->last_error) {
        $boutique_query_errors[] = $wpdb->last_error;
    }

    //write_log("result ". json_encode($result));
    return $result;
}

//עמודות התזכורת בטבלת המשימות - נוספות פעם אחת לכל מסד (בדיקות/ייצור) בטעינה הראשונה אחרי העדכון.
//sending_reminder - תאריך התזכורת (שדה בטופס), reminder_sent - האם המייל כבר נשלח (send_task_reminders)
add_action('init', 'boutique_ensure_tasks_reminder_columns');
function boutique_ensure_tasks_reminder_columns()
{
    if (get_option('boutique_tasks_reminder_columns') == 1) {
        return;
    }
    global $wpdb;
    $table = $wpdb->prefix . 'tasks';
    if (!$wpdb->get_var("SHOW TABLES LIKE '{$table}'")) {
        return;
    }
    if (!$wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'sending_reminder'")) {
        $wpdb->query("ALTER TABLE {$table} ADD sending_reminder DATE NULL");
    }
    if (!$wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'reminder_sent'")) {
        $wpdb->query("ALTER TABLE {$table} ADD reminder_sent TINYINT(1) NOT NULL DEFAULT 0");
    }
    if ($wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'sending_reminder'") && $wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'reminder_sent'")) {
        update_option('boutique_tasks_reminder_columns', 1, true);
    }
    else {
        write_log("boutique_ensure_tasks_reminder_columns failed: " . $wpdb->last_error);
    }
}

//עמודות חדשות בטבלאות - נוספות פעם אחת לכל מסד (בדיקות/ייצור) בטעינה הראשונה אחרי העדכון.
//עמודה חדשה: להוסיף ל-$columns (לפי טבלה) ולהעלות את מספר הגרסה ב-$version
add_action('init', 'boutique_ensure_table_columns');
function boutique_ensure_table_columns()
{
    $version = 4;
    $columns = array(
        "clients" => array(
            "mobile2" => "VARCHAR(50) NULL AFTER mobile",//טלפון נוסף
            "business_name" => "VARCHAR(255) NULL AFTER name",//שם העסק
        ),
        "suppliers" => array(
            "bank_number" => "VARCHAR(10) NULL",//מספר בנק (מהרשימה BANKS)
            "bank_branch" => "VARCHAR(10) NULL AFTER bank_number",//מספר סניף
            "bank_account" => "VARCHAR(30) NULL AFTER bank_branch",//מספר חשבון
        ),
        "specials" => array(
            "buy_unit" => "VARCHAR(10) NULL",//מבצע מחיר לפי כמות: יחידת "קנה כמות" (BUY_UNITS)
            "special_price" => "DECIMAL(10,2) NULL",//מבצע מחיר לפי כמות: מחיר המבצע לבקבוק
        ),
    );
    if (intval(get_option('boutique_table_columns_version')) >= $version) {
        return;
    }
    global $wpdb;
    $missing = array();
    foreach ($columns as $table_name => $table_columns) {
        $table = $wpdb->prefix . $table_name;
        if (!$wpdb->get_var("SHOW TABLES LIKE '{$table}'")) {
            $missing[] = $table_name;
            continue;
        }
        foreach ($table_columns as $column => $definition) {
            if (!$wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE '{$column}'")) {
                $wpdb->query("ALTER TABLE {$table} ADD {$column} {$definition}");
            }
            if (!$wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE '{$column}'")) {
                $missing[] = $table_name . "." . $column;
            }
        }
    }
    if (empty($missing)) {
        update_option('boutique_table_columns_version', $version, true);
    }
    else {
        write_log("boutique_ensure_table_columns failed (" . implode(", ", $missing) . "): " . $wpdb->last_error);
    }
}

//עמודות ההנחה (אחוזים) - 2 ספרות אחרי הנקודה. עמודה שלמה (INT) שמרה 0.11 כ-0.
//פעם אחת לכל מסד (בדיקות/ייצור): רק עמודה שלמה או DECIMAL עם פחות מ-2 ספרות משתנה ל-DECIMAL(10,2), עם אותו NULL וברירת מחדל
add_action('init', 'boutique_ensure_discount_columns');
function boutique_ensure_discount_columns()
{
    if (get_option('boutique_discount_columns') == 1) {
        return;
    }
    global $wpdb;
    $columns = array(
        "specials" => "discount",
        "orders" => "discount",
        "order_products" => "discount_percent",
    );
    $failed = array();
    foreach ($columns as $table_name => $column_name) {
        $table = $wpdb->prefix . $table_name;
        $column = $wpdb->get_row($wpdb->prepare(
            "SELECT DATA_TYPE, NUMERIC_SCALE, IS_NULLABLE, COLUMN_DEFAULT FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s",
            $table, $column_name));
        if (!$column) {
            $failed[] = "{$table_name}.{$column_name} not found " . $wpdb->last_error;
            continue;
        }
        $type = strtolower($column->DATA_TYPE);
        $is_integer = in_array($type, array("tinyint", "smallint", "mediumint", "int", "bigint"));
        $short_decimal = $type == "decimal" && intval($column->NUMERIC_SCALE) < 2;
        if (!$is_integer && !$short_decimal) {
            continue;//כבר שומרת ספרות אחרי הנקודה (DECIMAL(x,2), FLOAT, טקסט)
        }
        $null = $column->IS_NULLABLE == "YES" ? "NULL" : "NOT NULL";
        $default_value = $column->COLUMN_DEFAULT === null ? "" : trim($column->COLUMN_DEFAULT, "'");
        $default = is_numeric($default_value) ? " DEFAULT " . floatval($default_value) : "";
        if ($wpdb->query("ALTER TABLE {$table} MODIFY {$column_name} DECIMAL(10,2) {$null}{$default}") === false) {
            $failed[] = "{$table_name}.{$column_name}: " . $wpdb->last_error;
            continue;
        }
        write_log("boutique_ensure_discount_columns: {$table_name}.{$column_name} changed from {$type} to DECIMAL(10,2)");
    }
    if (empty($failed)) {
        update_option('boutique_discount_columns', 1, true);
    }
    else {
        write_log("boutique_ensure_discount_columns failed: " . implode(" | ", $failed));
    }
}

function pre_action_query($table_name, $row)
{
    $update = array();
    $fields = array();
    $values = array();

    foreach ($row as $key => $value) {
        if($key == "id") continue;
        $field = get_field($table_name, $key);
        if ($field != null) {
            if (!empty($value) && (isset($field["un_apostrophe"]) || $field["widget"] == "file" || $field["widget"] == "image")) {
                $value = str_replace("₪", "", $value);
                $value = str_replace("%", "", $value);
                $value = str_replace(",", "", $value);
                $value = (float)$value;
            }

            $apostrophe = is_needed_apostrophe($field["widget"], isset($field["un_apostrophe"]),isset($field["save_as_text"]));
            array_push($fields, $key);
            array_push($values, ($value === null || $value === '' ? "NULL" : $apostrophe . $value . $apostrophe));
            array_push($update, $key . " = " . ($value === null || $value === '' ? "NULL" : $apostrophe . $value . $apostrophe));
        }
    }

    return array("fields" => $fields, "values" => $values, "update" => $update);
}

function run_action_query($table_name, $id, $action, $options)
{
    global $wpdb;

    switch ($action) {
        case "remove":
            $query = "DELETE FROM {$wpdb->prefix}" . $table_name;
            if($table_name == "orders"){
                run_query("DELETE FROM {$wpdb->prefix}order_products WHERE order_id = ".$id, "execute");
            }
            $table_options = array();
            if (array_key_exists($table_name, BOUTIQUE_TABLES)) {
                $table_options = BOUTIQUE_TABLES[$table_name];
            }
            else if (array_key_exists($table_name, BOUTIQUE_LISTS)) {
                $table_options = BOUTIQUE_LISTS[$table_name];
            }

            if(isset($table_options["linked_tables"])){
                $linked_tables = $table_options["linked_tables"];
                foreach($linked_tables["tables"] as $linked_table){
                    //לטבלה מקושרת אפשר להגדיר עמודה משלה ("field"), כשהשם שלה שונה מהעמודה המשותפת
                    $field = $linked_table["field"] ?? $linked_tables["field"];
                    $linked_table_name = $wpdb->prefix . $linked_table["table_name"];
                    switch ($linked_table["action"]){
                        case "update":
                            run_query("UPDATE {$linked_table_name} SET {$field} = NULL WHERE {$field} = ".intval($id), "execute");
                            break;
                        case "remove":
                            run_query("DELETE FROM {$linked_table_name} WHERE {$field} = ".intval($id), "execute");
                            break;
                    }
                }
            }
            //$id = 999999;
            break;
        case "update":
            $query = "UPDATE {$wpdb->prefix}".$table_name." SET ". implode(",", $options["update"]);
            break;
        case "new":
            $query = "INSERT INTO {$wpdb->prefix}" . $table_name . " (" . implode(",", $options["fields"]) . " ) 
                SELECT " . implode(",", $options["values"]);
            break;
    }
    if (!empty($id)) {
        if(str_contains($id, ',')){
            $query .= " where id in(" . $id.")";
        }
        else {
            $query .= " where id = " . $id;
        }
    }
    //write_log("query ".$query);
    $ok = run_query($query, "execute");
    return $ok;
}

add_action('wp_ajax_save_single_data', 'save_single_data');
function save_single_data()
{
    $table_name = $_POST["table_name"];
    $is_remove = isset($_POST["remove"]) && $_POST["remove"];
    //סוכן במשימות: רק עריכה של משימה שהוא רשום עליה כסוכן - בלי הוספה, בלי מחיקה ובלי העברה לסוכן אחר
    if ($table_name == "tasks" && is_agent()) {
        global $wpdb;
        $own_agent_id = intval(get_id_by_user());
        if ($is_remove || empty($_POST["id"])) {
            echo json_encode(array("status" => "failed", "msg" => $is_remove ? "אין לך הרשאה למחוק משימה" : "אין לך הרשאה להוסיף משימה"));
            wp_die();
        }
        $task_agent_id = intval($wpdb->get_var($wpdb->prepare("SELECT agent_id FROM {$wpdb->prefix}tasks WHERE id = %d", intval($_POST["id"]))));
        if ($task_agent_id != $own_agent_id) {
            echo json_encode(array("status" => "failed", "msg" => "אין לך הרשאה לעדכן את המשימה הזו"));
            wp_die();
        }
        $_POST["agent_id"] = $own_agent_id;
    }
    //סוכן בלקוחות: מוסיף ועורך רק לקוחות שלו, הסוכן נקבע לו תמיד, ואין לו מחיקה
    if ($table_name == "clients" && is_agent()) {
        global $wpdb;
        $own_agent_id = intval(get_id_by_user());
        if ($is_remove) {
            echo json_encode(array("status" => "failed", "msg" => "אין לך הרשאה למחוק לקוח"));
            wp_die();
        }
        if (!empty($_POST["id"])) {
            $client_agent_id = intval($wpdb->get_var($wpdb->prepare("SELECT agent_id FROM {$wpdb->prefix}clients WHERE id = %d", intval($_POST["id"]))));
            if ($client_agent_id != $own_agent_id) {
                echo json_encode(array("status" => "failed", "msg" => "אין לך הרשאה לעדכן את הלקוח הזה"));
                wp_die();
            }
        }
        $_POST["agent_id"] = $own_agent_id;
    }
    //משימה: תאריך התזכורת לפני השמירה - אם השתנה, התזכורת תישלח שוב בתאריך החדש (reminder_sent מתאפס אחרי השמירה)
    if ($table_name == "tasks" && !$is_remove && !empty($_POST["id"])) {
        global $wpdb;
        $old_reminder = (string)$wpdb->get_var($wpdb->prepare("SELECT sending_reminder FROM {$wpdb->prefix}tasks WHERE id = %d", intval($_POST["id"])));
        //הסוכן לפני השמירה - אם הוחלף, הסוכן החדש מקבל מייל (send_new_task_mail)
        $old_task_agent_id = intval($wpdb->get_var($wpdb->prepare("SELECT agent_id FROM {$wpdb->prefix}tasks WHERE id = %d", intval($_POST["id"]))));
    }
    //הזמנה שאושרה (done=1) - הזמנות הרכש כבר נשלחו לספקים, אסור לשנות אותה (גם מלשונית פתוחה או מכתובת עריכה). מחיקה מותרת
    if ($table_name == "orders" && !$is_remove && !empty($_POST["id"])) {
        global $wpdb;
        $order_done = $wpdb->get_var($wpdb->prepare("SELECT done FROM {$wpdb->prefix}orders WHERE id = %d", intval($_POST["id"])));
        if (!empty($order_done)) {
            echo json_encode(array("status" => "failed", "msg" => "ההזמנה כבר אושרה ולא ניתן לשנות אותה"));
            wp_die();
        }
    }
    //מחיקת סוכן שיש לו משימות פתוחות - חסומה: המחיקה מרוקנת את הסוכן במשימות (linked_tables), והן נשארו בלי אף אחד שאחראי עליהן
    if ($table_name == "agents" && $is_remove && !empty($_POST["id"])) {
        global $wpdb;
        $open_tasks = intval($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}tasks WHERE agent_id = %d AND status_id != 1", intval($_POST["id"]))));
        if ($open_tasks > 0) {
            $tasks_text = $open_tasks == 1 ? "משימה פתוחה אחת" : "{$open_tasks} משימות פתוחות";
            echo json_encode(array("status" => "failed", "msg" => "לא ניתן למחוק את הסוכן: יש לו {$tasks_text}.\nיש להעביר אותן לסוכן אחר או לסמן אותן כ\"בוצע\", ואז למחוק."));
            wp_die();
        }
    }
    //טבלאות עזר (ערים, אזורים, נושאים, סיבות החזרה) - הערך המוצג (העמודה הראשונה) חובה, בלי רווחים בלבד
    if (isset(BOUTIQUE_LISTS[$table_name]) && !$is_remove) {
        $main_column = BOUTIQUE_LISTS[$table_name]["columns"][0];
        $main_value = trim(wp_unslash((string)($_POST[$main_column["field_name"]] ?? "")));
        if ($main_value === "") {
            echo json_encode(array("status" => "failed", "msg" => "יש להזין " . $main_column["label"]));
            die();
        }
        //בחזרה עם ה-escaping של וורדפרס - הערכים נכנסים לשאילתה כמו שהם (pre_action_query)
        $_POST[$main_column["field_name"]] = wp_slash($main_value);
    }
    if (($table_name == "agents" || $table_name == "suppliers") && !$is_remove)  {
        //שם משתמש - לסוכנים ולספקים, סיסמה - לסוכנים בלבד. נשמרים רק ביוזר, לא בטבלה
        $raw_username = isset($_POST["username"]) ? trim(wp_unslash($_POST["username"])) : "";
        $username = sanitize_user($raw_username, true);
        $password = $table_name == "agents" && isset($_POST["password"]) ? wp_unslash($_POST["password"]) : "";
        unset($_POST["username"], $_POST["password"]);

        if ($username !== $raw_username) {
            echo json_encode(array("status" => "failed", "msg" => "שם המשתמש יכול להכיל רק אותיות באנגלית, ספרות והתווים . _ - @"));
            die();
        }
        if (!empty($password) && mb_strlen($password) < 8) {
            echo json_encode(array("status" => "failed", "msg" => "הסיסמה חייבת להכיל לפחות 8 תווים"));
            die();
        }
        //user_id לא נשלח בטופס - בעריכה מביאים אותו מהטבלה
        if (!empty($_POST["id"])) {
            $existing = get_data_table($table_name, array(array("filter_field" => "id", "filter_value" => intval($_POST["id"]))));
            $_POST["user_id"] = count($existing) > 0 ? $existing[0]->user_id : "";
            //המייל שהיה שמור ברשומה - לפיו יודעים אם המשתמש שינה את המייל בטופס
            $old_record_email = count($existing) > 0 ? trim((string)$existing[0]->email) : "";
        }

        //אין להוסיף או לעדכן סוכן/ספק עם מייל של מנהל
        if (!empty($_POST["email"]) && is_admin_email(wp_unslash($_POST["email"]))) {
            echo json_encode(array("status" => "failed", "msg" => "המייל שייך למנהל המערכת, יש להזין מייל אחר"));
            die();
        }

        if(empty($_POST["id"])) {
            $result = register_new_user1($_POST["name"], $_POST["email"], $table_name, $username, $password);
            if ($result == null || $result["status"] == "failed") {
                echo json_encode($result);
                die();
            }
            $_POST["user_id"] = $result["user_id"];
            $user_notice = $result["notice"] ?? "";
            $created_user_id = !empty($result["created"]) ? $result["user_id"] : 0;
        }
        else if(!empty($_POST["user_id"]) && ($bad_link = get_bad_user_link(intval($_POST["user_id"]), $table_name, intval($_POST["id"])))){
            //הרשומה מקושרת ליוזר שלא קיים, ליוזר של מנהל או ליוזר בתפקיד אחר (למשל סוכן שמקושר ליוזר של ספק).
            //לא נוגעים ביוזר הזה - הרשומה מקבלת יוזר משלה (לפי שם המשתמש, ובלי שם משתמש - לפי המייל) ומנותקת ממנו
            $result = register_new_user1($_POST["name"], $_POST["email"], $table_name, $username, $password);
            if ($result == null || $result["status"] == "failed") {
                $result["msg"] = "ה" . BOUTIQUE_TABLES[$table_name]["single"] . " " . str_replace("היה מקושר", "מקושר", $bad_link) . ", ולכן צריך ליצור לו משתמש חדש: " . ($result["msg"] ?? "");
                echo json_encode($result);
                die();
            }
            $_POST["user_id"] = $result["user_id"];
            $user_notice = "ה" . BOUTIQUE_TABLES[$table_name]["single"] . " " . $bad_link . " - " . ($result["notice"] ?? "");
            $created_user_id = !empty($result["created"]) ? $result["user_id"] : 0;
        }
        else if(!empty($_POST["user_id"])){
            global $wpdb;
            $user_id = intval($_POST["user_id"]);
            $user = get_userdata($user_id);
            $new_email = trim(wp_unslash($_POST["email"] ?? ""));
            if (empty($new_email)) {
                echo json_encode(array("status" => "failed", "msg" => "יש להזין מייל"));
                die();
            }
            $old_user_email = trim((string)$user->user_email);
            $single_name = BOUTIQUE_TABLES[$table_name]["single"];

            //המייל השתנה רק אם הוא שונה מהמייל שהיה שמור ברשומה. אם המייל ביוזר שונה אבל בטופס לא שינו -
            //לא יוצרים משתמש חדש (היוזר מתעדכן למייל של הרשומה בהמשך, אם המייל לא שייך ליוזר אחר)
            $email_changed = strcasecmp($old_record_email ?? "", $new_email) != 0;
            if ($email_changed && $old_user_email !== "" && strcasecmp($old_user_email, $new_email) != 0) {
                //המייל השתנה ולמשתמש יש את המייל הקודם: נוצר משתמש חדש עם המייל החדש (כל הבדיקות של סוכן/ספק חדש),
                //והמשתמש הקודם נמחק רק אחרי שהשמירה הצליחה
                $old_login = $user->user_login;
                //שם המשתמש של היוזר החדש: אם השם היה המייל הקודם (או שלא הוזן) - המייל החדש. שם משלו - נשאר
                $new_username = $username;
                if ($username === "" || (strcasecmp($username, $old_login) == 0 && strcasecmp($old_login, $old_user_email) == 0)) {
                    $new_username = "";
                }
                //אותו שם משתמש כמו הקודם - היוזר הקודם מקבל שם זמני עד שיימחק, כדי שלא תהיה התנגשות
                if ($new_username !== "" && strcasecmp($new_username, $old_login) == 0) {
                    $wpdb->update($wpdb->users, array("user_login" => $old_login . "__replaced_" . $user_id), array("ID" => $user_id));
                    clean_user_cache($user_id);
                    $renamed_old_user = array("id" => $user_id, "login" => $old_login);
                }
                $result = register_new_user1($_POST["name"], $new_email, $table_name, $new_username, $password);
                if ($result == null || $result["status"] == "failed" || intval($result["user_id"]) == $user_id) {
                    restore_renamed_user($renamed_old_user ?? null);
                    if ($result != null && $result["status"] != "failed") {
                        $result = array("status" => "failed", "msg" => "לא ניתן ליצור משתמש חדש עם המייל החדש");
                    }
                    $result["msg"] = "המייל של ה" . $single_name . " השתנה, ולכן צריך ליצור לו משתמש חדש: " . ($result["msg"] ?? "");
                    echo json_encode($result);
                    die();
                }
                $_POST["user_id"] = $result["user_id"];
                $created_user_id = !empty($result["created"]) ? $result["user_id"] : 0;
                $replaced_user_id = $user_id;
                $replaced_user_login = $old_login;
                $new_user = get_userdata(intval($result["user_id"]));
                $user_notice = "המייל השתנה - " . (!empty($result["created"]) ? "נוצר משתמש חדש: " : "שויך למשתמש: ") . ($new_user ? $new_user->user_login : "");
            }
            else {
                $change_login = !empty($username) && $username != $user->user_login;
                $username_error = $change_login ? get_username_error($username, $user_id) : "";
                if ($username_error) {
                    echo json_encode(array("status" => "failed", "msg" => $username_error));
                    die();
                }
                //מייל של יוזר אחר - נשמר רק ברשומה (סוכן/ספק), היוזר נשאר בלי מייל
                $user_email = $new_email;
                $email_owner = email_exists($user_email);
                if ($email_owner && $email_owner != $user_id) {
                    $user_email = "";
                    if ($old_user_email === "") {
                        $user_notice = "המייל שייך למשתמש אחר במערכת, ולכן נשמר רק ב" . $single_name . " והמשתמש נשאר בלי מייל";
                    }
                }
                else if ($old_user_email === "") {
                    $user_notice = "המייל עודכן גם במשתמש של ה" . $single_name;
                }
                $result = wp_update_user([
                    'ID'         => $user_id,
                    'display_name' => $_POST["name"],
                    'last_name'  => $_POST["name"],
                    'user_email' => $user_email,
                ]);
                if (is_wp_error($result)) {
                    echo json_encode(array("status" => "failed", "msg" => $result->get_error_message()));
                    die();
                }
                //wp_update_user לא משנה user_login - מעדכנים ישירות
                if ($change_login) {
                    $wpdb->update($wpdb->users, array("user_login" => $username), array("ID" => $user_id));
                    clean_user_cache($user_id);
                }
                if (!empty($password)) {
                    wp_set_password($password, $user_id);
                }
            }
        }
    }

    if($table_name == "specials"){
        write_log("post ".json_encode($_POST));
        $_POST["products_buy"] = json_encode($_POST["products_buy"]);
    }

    global $wpdb;
    if (isset($_POST["remove"]) && $_POST["remove"]) {
        $action = "remove";
        $result = array();
    } else {
        $action = isset($_POST["id"]) && !empty($_POST["id"]) ? "update" : "new";
        //write_log ('tablename '.$table_name. ' post '.json_encode ( $_POST));
        $result = pre_action_query ($table_name, $_POST);
    }

    $id = isset($_POST["id"]) ? $_POST["id"] : null;

    //מחיקת סוכן/ספק - היוזרים המקושרים נמחקים אחרי מחיקת הרשומה (delete_users_of_removed_records)
    $removed_user_ids = array();
    if ($action == "remove" && in_array($table_name, USER_EMAIL_TABLES) && !empty($id)) {
        $ids = array_map('intval', explode(',', $id));
        $removed_user_ids = $wpdb->get_col("SELECT DISTINCT user_id FROM {$wpdb->prefix}{$table_name} WHERE user_id > 0 AND id IN (" . implode(',', $ids) . ")");
    }

    //כל השאילתות של השמירה (הרשומה, הטבלאות המקושרות ושורות המשנה) בטרנזקציה אחת - אם אחת נכשלת, שום דבר לא נשמר
    global $boutique_query_errors;
    $boutique_query_errors = array();
    $wpdb->query("START TRANSACTION");

   // write_log("run_action_query ".json_encode($result));
    run_action_query ($table_name, $id, $action, $result);
    //מחיקת לקוח: החשבוניות שלו בגביה נמחקות רק אם בחרו בזה בחלון המחיקה (אחרת נשארות כמו שהן). באותה טרנזקציה
    if ($action == "remove" && $table_name == "clients" && !empty($_POST["delete_collection"]) && !empty($id) && is_manager()) {
        $client_ids = implode(',', array_map('intval', explode(',', $id)));
        run_query("DELETE FROM {$wpdb->prefix}collection WHERE client_id IN ({$client_ids})", "execute");
    }
    if (!$_POST["id"]) {
            $id = $wpdb->insert_id;
        //$id = $wpdb->get_var ("SELECT MAX(id) FROM {$wpdb->prefix}" . $table_name);
    }

    //write_log("save_single_data " .json_encode($_POST));
    $temp_list = array();
    $removed_list = array();
    if (isset($_POST["rows"])) {
        //write_log("rows ".json_encode($_POST["rows"]));

        foreach ($_POST["rows"] as $row) {
            if ($table_name == "agents") {
                if (empty($row["target"])) {
                    if ($row["id"]) {
                        $row["remove"] = true;
                    } else {
                        continue;
                    }
                }
                $sub_table_name = "agent_target_supplier";
                //write_log("row agent_target_supplier" . json_encode($row));
            }

            if ($table_name == "orders") {
                if (empty($row["count"])) {
                    if (!empty($row["id"])) {
                        $row["remove"] = true;
                    } else {
                        continue;
                    }
                }

                if (empty($row["order_id"])) {
                    $row["order_id"] = $id;
                }
                $sub_table_name = "order_products";
                // write_log("row order product" . json_encode($row));
            }

            if($table_name == "clients"){
                //write_log ("row to save" . json_encode ($row));

                if (empty($row["name"])) {
                    if ($row["id"]) {
                        $row["remove"] = true;
                    } else {
                        continue;
                    }
                }
                if (empty($row["main_client_id"])) {
                    $row["main_client_id"] = $id;
                }
                $sub_table_name = "clients_branches";
            }

            $action_product = (isset($row["id"]) && !empty($row["id"])) ?
                (isset($row["remove"]) && $row["remove"] ? "remove" : "update") : "new";
           // write_log ("action_product " . $action_product);
            //write_log ("row to save" . json_encode ($row));
            if($action_product == "new" && $sub_table_name == "order_products") {
                $copy =  $row;
                unset($row["temp_id"]);
                //write_log ('copy '.json_encode ($copy).' row '.json_encode ($row));
            }
            //גם שורות בונוס/מבצע: בלי זה השורה נשארה בדפדפן עם המספר הישן, וכשהכמות עלתה שוב העדכון הלך לשורה שנמחקה והמבצע לא נשמר
            if($action_product == "remove" && $sub_table_name == "order_products") {
                $removed_list[]=$row["id"];
            }
            $result = pre_action_query ($sub_table_name, $row);

            //write_log("result to save" . json_encode($result));
            run_action_query ($sub_table_name, $row["id"], $action_product, $result);
            //== ולא = : השמה כאן הפכה שמירה של לקוח/סוכן עם שורה חדשה (סניף/יעד) לשמירה של הזמנה, ושאר השורות טופלו כמוצרים בהזמנה
            if($action_product == "new" && $table_name == "orders") {
                $copy["id"] = $wpdb->insert_id;
                $temp_list[] = $copy;
            }
        }
    }

    if (!empty($boutique_query_errors)) {
        $wpdb->query("ROLLBACK");
        //יוזר שנוצר בשביל הרשומה הזו - מוחקים, כדי שלא יישאר יוזר בלי רשומה
        if (!empty($created_user_id)) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($created_user_id);
        }
        //המשתמש הקודם (מייל שהשתנה) נשאר כמו שהיה - כולל שם המשתמש
        restore_renamed_user($renamed_old_user ?? null);
        write_log("save_single_data failed ({$table_name}, {$action}): " . implode(" | ", $boutique_query_errors));
        $failed_msg = $action == "remove" ? "המחיקה נכשלה, שום דבר לא נמחק." : "השמירה נכשלה, השינויים לא נשמרו.";
        echo json_encode(array("status" => "failed", "msg" => $failed_msg . " יש לנסות שוב, ואם הבעיה חוזרת לפנות למנהל המערכת"));
        wp_die();
    }
    $wpdb->query("COMMIT");

    if (isset($old_reminder) && $action == "update" && $old_reminder !== (string)($_POST["sending_reminder"] ?? "")) {
        $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}tasks SET reminder_sent = 0 WHERE id = %d", intval($id)));
    }
    //משימה חדשה, או משימה שהועברה לסוכן אחר - מייל לסוכן עם קישור למשימה
    //  ובהודעה אחרי השמירה - אם המייל נשלח (user_notice)
    if ($table_name == "tasks" && !empty($_POST["agent_id"])) {
        $is_reassign = $action == "update" && isset($old_task_agent_id) && $old_task_agent_id != intval($_POST["agent_id"]);
        if ($action == "new" || $is_reassign) {
            $user_notice = send_new_task_mail($id, $is_reassign) ? "נשלח מייל לסוכן" : "לא נשלח מייל לסוכן";
        }
    }

    //מחיקת היוזרים - רק אחרי שמחיקת הרשומה נשמרה
    $user_notice = $action == "remove" ? delete_users_of_removed_records($removed_user_ids) : ($user_notice ?? "");
    //מייל שהשתנה - המשתמש הקודם נמחק עכשיו, אחרי שהרשומה כבר מקושרת למשתמש החדש
    if (!empty($replaced_user_id)) {
        $deleted_notice = delete_users_of_removed_records(array($replaced_user_id));
        $user_notice .= !get_userdata($replaced_user_id)
            ? ". המשתמש הקודם נמחק."
            : ". " . ($deleted_notice ?: "המשתמש הקודם (" . $replaced_user_login . ") לא נמחק") . ".";
    }
    //סוכן/ספק שנוצר לו משתמש חדש - מייל עם שם המשתמש וקישור לבחירת סיסמה (רק אחרי שהשמירה הצליחה)
    if (in_array($table_name, USER_EMAIL_TABLES) && !empty($created_user_id)) {
        $record_email = trim(wp_unslash($_POST["email"] ?? ""));
        $single_name = BOUTIQUE_TABLES[$table_name]["single"];
        $welcome_sent = send_new_agent_welcome_email($created_user_id, $record_email, !empty($password));
        //שם המשתמש מגיע במייל - בהודעה מציגים אותו רק כשהמייל לא נשלח
        $created_user = get_userdata($created_user_id);
        if ($welcome_sent && $created_user) {
            $user_notice = str_replace(": " . $created_user->user_login, "", $user_notice);
        }
        $user_notice = rtrim($user_notice, ". ") . ". ";
        $user_notice .= $welcome_sent ? "נשלח מייל לבחירת סיסמה." : "לא נשלח מייל - לכניסה ראשונה יש להשתמש ב'שכחתי סיסמה'.";
    }
    //הודעה אחרי הוספה (מה נוסף, ומה נעשה עם היוזר של סוכן/ספק) ואחרי מחיקה
    $message = "";
    $table_info = BOUTIQUE_TABLES[$table_name] ?? (BOUTIQUE_LISTS[$table_name] ?? array());
    if (isset($table_info["single"])) {
        $is_female = ($table_info["male_female"] ?? "male") == "female";
        if ($action == "new") {
            $message = ($is_female ? "נוספה " : "נוסף ") . $table_info["single"] . ($is_female ? " חדשה" : " חדש");
            if (!empty($user_notice)) {
                $message .= "<br>" . esc_html($user_notice);
            }
        }
        else if ($action == "update" && !empty($user_notice)) {
            $message = "השינויים נשמרו<br>" . esc_html($user_notice);
        }
        else if ($action == "remove") {
            $message = "ה" . $table_info["single"] . ($is_female ? " נמחקה" : " נמחק");
            if (!empty($user_notice)) {
                $message .= "<br>" . esc_html($user_notice);
            }
        }
    }

    echo json_encode (array(
        'status' => 'success',
        'id' => $id,
        'message' => $message,
        'redirect' => (isset($_POST["previous_page"]) ? $_POST["previous_page"] : ''),
        'temp_list'=>$temp_list,
        'removed_list'=>$removed_list,
    ));
    wp_die ();

}
function get_data_table($table_name, $filters=null, $orderby = null, $join_filter=null)
{
    global $wpdb;
    $apostrophe = "";
    if (array_key_exists($table_name, BOUTIQUE_TABLES)) {
        $columns = BOUTIQUE_TABLES[$table_name]["columns"];
    }
    else if (array_key_exists($table_name, BOUTIQUE_LISTS)) {
        $columns = BOUTIQUE_LISTS[$table_name]["columns"];
    }
    //$columns = BOUTIQUE_TABLES[$table_name]["columns"];
    $join = "";

    $query = "SELECT ".$wpdb->prefix.$table_name.".id, ";
    $i = 0;
    foreach ($columns as $column) {
        if(!isset($column["field_name"]) || isset($column["widget"]) && $column["widget"] == "table" ||
            isset($column["not_in_query"]))continue;

        if(isset($column['join_table_from'])) {
            //קישור של טבלה אחרת עם טבלה אחרת
            // למשל חשבוניות יש צורך לקשר לקוחות עם סוכנים
            /*            "join_table_from" => "clients", "join_table" => "agent"
                        "join_table"."join_value"
                        "join_table_from"."field_name" =  "join_table"."id"*/
            $query .= $wpdb->prefix.$column['join_table'].".id as ".$column['join_table']."_id".", ". $wpdb->prefix.$column['join_table'].".".$column["join_value"]. " AS " . substr($column['join_table'], 0, -1) . "_" . $column['join_value']. ", ";
            $join .= " LEFT JOIN ".$wpdb->prefix.$column['join_table']." ON " . $wpdb->prefix . $column["join_table_from"] . "." . $column["field_name"] . " = " . $wpdb->prefix . $column['join_table'] . ".id";
        }
        else {
            $query .= $wpdb->prefix . $table_name . "." . $column["field_name"] . ", ";

            if (isset($column['join_table'])) {
                if (isset($column['join_value'])) {
                    $query .= $wpdb->prefix . $column['join_table'] . "." . $column['join_value'] . " AS " . substr($column['join_table'], 0, -1) . "_" . $column['join_value'] . ", ";
                } else if (isset($column['join_values_select'])) {
                    foreach ($column['join_values_select'] as $join_values_select) {
                        $query .= $wpdb->prefix . $column['join_table'] . "." . $join_values_select. " AS " . substr($column['join_table'], 0, -1) . "_" . $join_values_select . ", ";
                    }
                } else {
                    $query .= $wpdb->prefix . $column['join_table'] . ".*, ";
                }

                if (isset($column['join_field'])) {
                    $join .= " LEFT JOIN " . $wpdb->prefix . $column['join_table'] . " ON " . $wpdb->prefix . $table_name . "." . $column["field_name"] . " = " . $wpdb->prefix . $column['join_table'] . "." . $column['join_field'];
                } else {
                    $join .= " LEFT JOIN " . $wpdb->prefix . $column['join_table'] . " ON " . $wpdb->prefix . $table_name . "." . $column["field_name"] . " = " . $wpdb->prefix . $column['join_table'] . ".id";
                }
            }
        }
    }

    if($table_name=="order_products") {
        $query .= " {$wpdb->prefix}products.name, ";
        $join .= " LEFT JOIN {$wpdb->prefix}products  
                    ON {$wpdb->prefix}order_products.product_id = {$wpdb->prefix}products.id " .
            (empty($join_filter) ? '' : "AND " . $join_filter);
    }

    $query = substr($query,0,-2);
    $query .= " FROM ".$wpdb->prefix.$table_name. $join;
    if($filters!=null) {
        $filter_str = array();
        foreach ($filters as $filter) {
            if(!isset($filter["filter_type"])){
                $filter["filter_type"]="";
            }
            //write_log("filter ".json_encode($filter));
            if ($filter["filter_field"] == "id") {
                $filter_field = $wpdb->prefix . $table_name . "." . $filter["filter_field"];
                $apostrophe = "";
            } else {
                $filter_field = (isset($filter["filter_table"]) ? $wpdb->prefix . $filter["filter_table"] . "." : "") . $filter["filter_field"];
                $field = get_field($table_name, $filter["filter_field"]);
                if ($field != null && isset($filter["filter_value"]) && $filter["filter_value"] != null) {
                    $apostrophe = is_needed_apostrophe($field["widget"], isset($field["un_apostrophe"]), isset($field["save_as_text"]));
                }
            }

            switch ($filter["filter_type"]) {
                case "dateime":
                    $filter_str[] = "".$filter_field . " " . $filter["filter_ratio"] . " " . $filter["filter_value"];
                    break;
                case "date":
                    $filter_str[] ="DATE(" .$filter_field . ") " . $filter["filter_ratio"] . " " . $filter["filter_value"];
                    break;
                case "null":
                    $filter_str[] = $filter_field . " is null ";
                    break;
                case "not_null":
                    $filter_str[] = $filter_field . " is not null ";
                    break;
                case "array":
                    $filter_str[] = $filter_field . " in ( " . $apostrophe . $filter["filter_value"] . $apostrophe . ")";
                    break;
                case "!=":
                    if($filter["filter_value"]){
                        $filter_str[] = $filter_field . " != " . $apostrophe . $filter["filter_value"] . $apostrophe;
                    }
                    break;
                case "between":
                    $filter_str[] = $filter_field . " between " .$apostrophe . $filter["filter_value"][0] .$apostrophe ." AND ".$apostrophe .$filter["filter_value"][1].$apostrophe;
                    break;
                case "filter":
                    $filter_str[] = $filter["filter_value"];
                    break;
                default:
                    $filter_str[] = $filter_field . " = " . $apostrophe . $filter["filter_value"] . $apostrophe;
                    break;
            }
        }
        $query .= " WHERE " . implode(" AND ", $filter_str);

    }

    if($orderby != null){
        $order_parts = array();
        foreach ($orderby as $key=>$order) {
            $order_parts[] = $key ." ".($order ?? '');
        }
        $query .= " ORDER BY " . implode(", ", $order_parts);
    }

    //echo $query;
   // write_log("query ".$query);
    $result = run_query ($query);
   //write_log("res ".json_encode($result));
    return $result ;
}

function get_list($list_name,$filter = '',$table_display =false)
{
    global $wpdb;
    if (array_key_exists ($list_name, BOUTIQUE_LISTS)) {
        $page_info = BOUTIQUE_LISTS[$list_name];
    } else if (array_key_exists ($list_name, BOUTIQUE_TABLES)) {
        $page_info = BOUTIQUE_TABLES[$list_name];
    }
    $table_name=$list_name;
    $join="";
    $field_name = $page_info["columns"][0]["field_name"];
    if ($table_display) {
        $query = "SELECT {$wpdb->prefix}{$table_name}.id ,";
        foreach ($page_info["columns"] as $column) {
            if (isset($column['join_table'])) {
                if(isset($column['join_value'])) {
                    $query .= $wpdb->prefix . $column['join_table'] . "." . $column['join_value'] . " AS " . $column['join_value'] . ", ";
                }
                else{
                    $query .= $wpdb->prefix . $column['join_table'] . ".*, " ;
                }
                $join .= " LEFT JOIN " . $wpdb->prefix.$column['join_table'] . " ON " .$wpdb->prefix. $table_name . "." . $column["field_name"] . " = " . $wpdb->prefix.$column['join_table'] . ".id";
            }
            $query .= $column["field_name"].", ";
        }
        $query = substr ($query,0,-2);
    }
    else {
        $query = "SELECT id as value , ". $field_name . " as text";
    }
    if(isset($page_info["data-field"])) {
        $query .= ", ".$page_info["data-field"];
    }
    $table_name=$list_name;
    $query .= " FROM ".$wpdb->prefix.$table_name.$join;

    //הסינון הקבוע של הטבלה (למשל לקוחות לא חסומים) וגם הסינון שהתקבל (למשל הלקוחות של הסוכן) - שניהם יחד
    $where = array();
    if(!empty($page_info["filter"])){
        $where[] = "(" . $page_info["filter"] . ")";
    }
    if(!empty($filter)){
        $where[] = "(" . $filter . ")";
    }
    if($where){
        $query .= " WHERE " . implode(" AND ", $where);
    }
    $query .= " ORDER BY ".$field_name;
    $list = run_query($query);
    return $list;
}

add_action('wp_ajax_new_chat_ajax', 'new_chat_ajax');
function new_chat_ajax()
{
    global $wpdb;
    boutique_ensure_chat_text_column();
    $table = $wpdb->prefix . "chat";
    $task_id = intval($_POST['task_id']);
    $text = trim(wp_unslash($_POST['text']));//WP מוסיף לוכסנים ל-POST
    if ($task_id <= 0 || $text === "") {
        wp_send_json(["rows" => [], "add_message" => true, "sent" => false]);
    }
    //שמירה בטוחה - גרשים, מירכאות וירידות שורה נשמרים כמו שהם
    //NOW() של מסד הנתונים, כמו הסינון של 30 הדקות ב-get_chat_ajax
    $ok = $wpdb->query($wpdb->prepare("INSERT INTO {$table} (text, task_id, user_id, date) VALUES (%s, %d, %d, NOW())", $text, $task_id, get_current_user_id()));
    if (!$ok) {
        write_log("new_chat_ajax failed: " . $wpdb->last_error);
        wp_send_json(["rows" => [], "add_message" => true, "sent" => false, "message" => "ההודעה לא נשמרה, יש לנסות שוב"]);
    }
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $wpdb->insert_id));
    foreach ($rows as $row){
        $row->logo = get_logo_chat($row->user_id);
    }
    wp_send_json([
        "rows" => $rows,
        "add_message" => true,
        "sent" => true
    ]);
}

//עמודת הטקסט של הצ'אט: אם היא קצרה (VARCHAR וכדומה) - הרחבה חד-פעמית ל-TEXT, עם אותו קידוד ואותו NULL
function boutique_ensure_chat_text_column()
{
    if (get_option('boutique_chat_text_column') == 1) {
        return;
    }
    global $wpdb;
    $table = $wpdb->prefix . "chat";
    $column = $wpdb->get_row($wpdb->prepare(
        "SELECT DATA_TYPE, CHARACTER_SET_NAME, COLLATION_NAME, IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'text'",
        $table));
    if (!$column) {
        write_log("boutique_ensure_chat_text_column: column not found " . $wpdb->last_error);
        return;
    }
    if (in_array(strtolower($column->DATA_TYPE), array("char", "varchar", "tinytext"))) {
        $charset = $column->CHARACTER_SET_NAME ? " CHARACTER SET {$column->CHARACTER_SET_NAME} COLLATE {$column->COLLATION_NAME}" : "";
        $null = $column->IS_NULLABLE == "YES" ? "NULL" : "NOT NULL";
        if ($wpdb->query("ALTER TABLE {$table} MODIFY text TEXT{$charset} {$null}") === false) {
            write_log("boutique_ensure_chat_text_column failed: " . $wpdb->last_error);
            return;
        }
        write_log("boutique_ensure_chat_text_column: text changed from {$column->DATA_TYPE} to TEXT");
    }
    update_option('boutique_chat_text_column', 1, true);
}
//'.wp_get_attachment_url(9).'
function get_logo_chat($user_id){
    if(is_manager(get_user_by('ID', $user_id))) {
        return '<img class="user-logo" src="https://kosherboutique.co.il/wp-content/themes/boutique/assets/images/logo_icon.png"/>';
    }
    else{
        return '<span class="user-logo"></span>';
    }
}

add_action('wp_ajax_get_chat_ajax', 'get_chat_ajax');
function get_chat_ajax()
{
    //write_log("task ".$_POST['task_id']);
    date_default_timezone_set('Asia/Jerusalem');
    $filters=array();
    $filters[]=array("filter_field" => "task_id", "filter_value"=>$_POST['task_id']);
    $filters[]=array("filter_field" => "date", "filter_value"=>"NOW() - interval 30 minute","filter_type"=>"dateime","filter_ratio"=>">");
    $rows = get_data_table("chat",$filters);
    //write_log("chat rows ".json_encode($rows));
    foreach ($rows as $row){
        $row->logo = get_logo_chat($row->user_id);
    }
    wp_send_json([
        "rows" => $rows,
        "add_message" => true
    ]);
}

?>