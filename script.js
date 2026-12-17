let xhr;
function getParameterByName(name){
    name = name.replace(/[\[]/, '\\[').replace(/[\]]/, '\\]');
    var regex = new RegExp('[\\?&]' + name + '=([^&#]*)');
    var results = regex.exec(location.search);
    var value = results === null ? '' : decodeURIComponent(results[1].replace(/\+/g, ' '));
    return value;
}
jQuery(document).ready(function($){
    var currentUrl = window.location.pathname;
    var subjectPage = getParameterByName("subject")

    //הודעה ששמרנו לפני מעבר העמוד (reload_page)
    var pendingMessage = sessionStorage.getItem('slider_message');
    if (pendingMessage) {
        sessionStorage.removeItem('slider_message');
        show_slider_message(pendingMessage);
    }

    if (currentUrl.includes('manage-lists'))
    {
        var selected = jQuery("ul.tables-list li:first-child")
        selected.addClass("selected");
        getTableAjaxData(null,{tableName:selected.data("list-name")});
    }

    if(subjectPage == "orders" && window.location.pathname.includes('single') && jQuery('input[name=return_certificate]').val() == "1"){
        jQuery('input[name=discount]').closest("div").hide();
        jQuery('input[name=for_payment]').closest("div").hide();
    }

    if(subjectPage == "orders" && getParameterByName("action") && getParameterByName("action") != "readonly") {

        setInterval(function () {
                    automaticOrderSaving();
                //לשאול את פרידי לבדוק אם נגעו ב-2 דקות האלו לשמור ואם לא אז לא לשמור אולי לעשות שרק אם עזבו את המסך ולא נגעו בו כבר יותר מ2 דקות אז ללכת לשמירה
        }, 12000); // 120000 מילישניות = 2 דקות
    }

    if(subjectPage == "tasks" && getParameterByName("action") == "edit"){
        //בפתיחת המשימה הצ'אט גלול להודעה האחרונה - גם אחרי שהתמונות (הלוגו) נטענו ושינו את הגובה
        scrollChatToBottom();
        jQuery(window).on("load", scrollChatToBottom);
           setInterval(function () {
            var postData = [
                {name: "action", value: "get_chat_ajax"},
                {name: "task_id", value: getParameterByName("id")},
            ];
            call_ajax_function(postData,"onAddChat");
        }, 10000); // 120000 מילישניות = 2 דקות
    }

    jQuery('input, select, textarea').change(function (){
        //לבדוק אם רק הוסיפו מוצר חדש וכמות וכו'
        // לבדוק שבכל האפשרויות הוא רואה שהרשומה עודכנה
        jQuery('input[name=dirty]').val("1");
    })

    //צריך לבדוק מתי לא לתת לצאת לפני שאלה האם לצאת בלי שמירה
    //כרגע אני עושה רק על לחצן בטל או logout
    // a, button:not(.save)

     if (window.location.pathname.includes('single')) {
        jQuery('a.cancel, .logout-button, ul.menu li a ').click(function (e) {
            if (jQuery('input[name=dirty]').val() == "1") {
                if(subjectPage == "orders"){
                    automaticOrderSaving();
                }
                else {
                    const confirmation = confirm('הערכים עדיין לא נשמרו. האם אתה בטוח שברצונך לצאת ללא שמירה?');
                    if (!confirmation) {
                        e.preventDefault(); // מניעת לחיצה אם המשתמש לא מאשר
                    }
                }
            }
        });
    }

    //מחיר מוצר בקטלוג - עד 3 ספרות אחרי הנקודה, בלי להשלים אפסים (12.5 נשאר 12.5).
    //מאותחל בנפרד ולא ב-update אחרי האתחול הכללי: האתחול עם mDec 1 כבר מעגל את הערך השמור (12.345 -> 12.3)
    var productPriceInputs = subjectPage == "products" ? jQuery('input[name=price][data-a-sign="₪"]') : jQuery();
    productPriceInputs.autoNumeric('init', {
        vMin: '-9999999999999',
        mDec: 3,
        aPad: false,
        aSign: '₪',
        wEmpty: 'empty'
    });
    //מחיר לבקבוק - 2 ספרות אחרי הנקודה (מבצע מחיר לפי כמות): מחיר המבצע בטופס מבצע, והמחיר בשורות ההזמנה
    //(שמקבל את מחיר המבצע כמו שהוא). גם הם מאותחלים בנפרד, מאותה סיבה
    var unitPriceInputs = subjectPage == "specials" ? jQuery('input[name=special_price][data-a-sign="₪"]') :
        (subjectPage == "orders" ? jQuery('td.order_price input[data-a-sign="₪"]') : jQuery());
    unitPriceInputs.autoNumeric('init', {
        vMin: '-9999999999999',
        mDec: 2,
        aSign: '₪',
        wEmpty: 'empty'
    });
    jQuery('input[data-a-sign=₪]').not(productPriceInputs).not(unitPriceInputs).autoNumeric('init', {
        vMin: '-9999999999999',
        mDec: 1,
        aSign: '₪',
        wEmpty: 'empty'
    });
    //שדות האחוז הם כולם הנחות (בהזמנה, בשורת מוצר, במבצע) - עד 2 ספרות אחרי הנקודה, בלי להשלים אפסים (10% נשאר 10%)
    jQuery('input[data-a-sign="%"]').autoNumeric('init', {
        vMin: '-9999999999999',
        mDec: 2,
        aPad: false,
        wEmpty: 'empty',
        aSign: '%',
        pSign: 's'
    });

    // שדה שיש בו רק רווחים נחשב ריק (גם בשדות חובה). הבדיקה בלבד - הערך שנשלח לא משתנה. סיסמאות לא נבדקות כך
    jQuery.validator.setDefaults({
        normalizer: function (value) {
            if (typeof value !== 'string' || /password/i.test(this.name || '')) {
                return value;
            }
            return value.trim();
        }
    });

    // הגדרות הוולידציה - מופעלות על כל טופס בזמן השליחה (ראו submit של .site_form)
    var validateOptions = {
        rules: {
            'input, textarea':{ required: true},
            email: {
                required: true,
                email: true
            },
            // בלי minlength כללי - כדי לא לחסום התחברות עם סיסמה ישנה קצרה.
            // בטופס סוכן האורך נבדק לפי minlength שעל השדה
            password: {
                required: function (element) { return !isAgentForm(element); }
            },
            confirm_password: {
                required: true,
                equalTo: "#password"
            }

        },
        messages: {
            email: {
                //required: "אנא הזן כתובת אימייל",
                email: "אנא הזן כתובת אימייל תקינה"
            },
            password: {
                required: "אנא הזן סיסמה",
                minlength: "הסיסמה חייבת להיות לפחות 8 תווים"
            },
            confirm_password: {
                required: "אנא הזן סיסמת אישור",
                equalTo: "סיסמת האישור אינה תואמת"
            }

        }};
    jQuery("form").each(function () {
        jQuery(this).validate(validateOptions);
    });

    jQuery('.user-logged:not(.popup-logout)').click(function(){
        jQuery('.popup-logout').toggleClass("hidden");
    });

    jQuery('.logout-button').click(function(){
        jQuery.ajax({
            type: "GET",
            url: "/wp-admin/admin-ajax.php",
            data: { action: 'user_logout' },
            success: function (output) {
                location.reload();
            }
        });
    });

    jQuery('body').on('click', '.forgot-password-retry', function(){
        var $form = jQuery(this).closest('form');
        jQuery(this).addClass('d-none');
        $form.find('#form_error_msgs_container').html('').removeClass('margin-bottom-20');
        $form.find('.forgot-password-fields').removeClass('d-none');
    });

    jQuery('#login_forgot_password_btn').click(function(){
        forgot_password_state();
    });

    jQuery('.popup .btn.cancel, .popup .close-popup').click(function(){
        closePopup();
    });

    let clickedButton = null;

    jQuery('body').on('click', '.site_form button[type="submit"], .site_form input[type="submit"]', function() {
        clickedButton = this;
    });

    jQuery('body').on('submit', '.site_form', function(e) {
        e.preventDefault();
        var $form = jQuery(this);
        //"שמור" בהזמנה בזמן שהשמירה האוטומטית רצה - מחכים שתסתיים ואז שולחים.
        //בעבר השמירה האוטומטית בוטלה בדפדפן אבל נשמרה בשרת, והשורות החדשות נשמרו פעמיים
        if ($form.is(getOrderForm()) && isOrderAutoSaving()) {
            if (!$form.data('waiting-auto-save')) {
                $form.data('waiting-auto-save', true);
                $form.find('[type="submit"]').prop('disabled', true);
                orderAutoSaveXhr.always(function () {
                    $form.data('waiting-auto-save', false);
                    $form.find('[type="submit"]').prop('disabled', false);
                    $form.trigger('submit');
                });
            }
            return;
        }
        // validate() מחזיר את הוולידטור הקיים, או יוצר אחד עם ההגדרות לטופס שנוצר אחרי טעינת הדף
        $form.validate(validateOptions);
        if (!$form.valid()) {
            return;
        }

        if (subjectPage == "orders" && jQuery('.page.single').length > 0){//עמוד הזמנה
            filterOrderProdoctsRowsToSave();
        }

        if (subjectPage == "specials" && jQuery('.page.single').length > 0){//עמוד מבצעים
            var type_id = jQuery(".page.single select[name=type]").find('option:selected').val();
            var good = true;
            switch (type_id){
                case "1":
                    jQuery('.page.single input[name=price_more]').val("");
                    jQuery('.page.single input[name=discount]').val("");

                    if(!(jQuery('.page.single input[name=buy]').val() &&
                    jQuery('.page.single input[name=get]').val() &&
                    jQuery('.page.single select[name=product_get]').val() )){
                        good = false;
                    }
                    break;
                case "2":
                    jQuery('.page.single input[name=buy]').val("");
                    jQuery('input[name="products_buy[]"]').prop('checked', false);
                    if(!jQuery('.page.single input[name=price_more]').val() ||
                        !(jQuery('.page.single input[name=discount]').val() ||
                        jQuery('.page.single input[name=get]').val() && jQuery('.page.single select[name=product_get]').val())){
                        good = false;
                    }
                    break;
                case "3":
                    jQuery('.page.single input[name=price_more]').val("");
                    jQuery('.page.single input[name=discount]').val("");
                    jQuery('.page.single input[name=get]').val("");
                    jQuery('.page.single select[name=product_get]').val("");
                    jQuery('.page.single input[name=buy]').val("");//11+1 - הסף קבוע (4 ארגזים)
                    //בלי מוצרים מסומנים - המבצע על כל המוצרים של הספק (12 בקבוקים בארגז)

                    break;
                case "4"://מחיר מבצע לפי כמות - מוצר אחד, כמות ויחידה, מחיר לבקבוק
                    jQuery('.page.single input[name=price_more]').val("");
                    jQuery('.page.single input[name=discount]').val("");
                    jQuery('.page.single input[name=get]').val("");
                    jQuery('input[name="products_buy[]"]').prop('checked', false);
                    jQuery('.page.single input[name=products_buy]').val("");//המוצר של המבצע הוא product_get
                    if (!(jQuery('.page.single select[name=product_get]').val() &&
                        parseInt(jQuery('.page.single input[name=buy]').val()) > 0 &&
                        jQuery('.page.single input[name=buy_unit]').val() &&
                        parseFloat(jQuery('.page.single input[name=special_price]').autoNumeric('get')) > 0)) {
                        good = false;
                    }
                    break;
            }
            if (type_id != "4") {//שדות של מבצע מחיר לפי כמות - לא נשמרים בסוגים אחרים
                jQuery('.page.single input[name=buy_unit]').val("");
                jQuery('.page.single input[name=special_price]').val("");
            }

            if(!good){
                $form.find('#form_error_msgs_container').html('נא להכניס את כל הנתונים של המבצע לפני שמירה');
                $form.find('#form_error_msgs_container').addClass("margin-bottom-20");
                return;
            }
        }
        $form.find('[type="submit"]').find(".animation-sending").append('<iconify-icon icon="svg-spinners:12-dots-scale-rotate"></iconify-icon>');
        $form.addClass('disabled').find('[type = "submit"]').prop('disabled', true);

        //$form.addClass('disabled').find('[type="submit"]').prop('disabled', true);
        //grecaptcha.execute(globalVars.recaptcha_key, {action: 'submit'})
        //.then(function (token) {
        $form.find('#form_error_msgs_container').html('');
        $form.find('#form_error_msgs_container').removeClass("margin-bottom-20");

        if(jQuery(clickedButton).hasClass("block-client")){
            var blocked = "0";
            if(jQuery('input[name=blocked]').val()!="1"){
                blocked = "1";
            }
            jQuery('input[name=blocked]').val(blocked);
        }

        var formData = new FormData($form[0]);
        formData.append('action', 'send_site_forms');
        //הזמנה: שורות מוצרים שמוסתרות בחיפוש/סינון לא בטופס שבדף - מוסיפים אותן, אחרת השינויים בהן לא נשמרים
        if ($form.is(getOrderForm())) {
            jQuery.each(hiddenOrderRowsFields(), function (k, field) {
                formData.append(field.name, field.value);
            });
        }
        //שדות שהוצגו עם שם אחר כדי שכרום לא יציע ערכים שמורים (design_tool.php) - נשלחים בשם האמיתי
        $form.find('[data-real-name]').each(function () {
            formData.delete(this.name);
            formData.set(jQuery(this).data('real-name'), this.value);
        });

        if (xhr && xhr.readyState != 4)
            xhr.abort();
        xhr = jQuery.ajax({
            url: "/wp-admin/admin-ajax.php",//globalVars.ajaxurl,
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            method: 'POST'
        }).done(function (data) {
            $form.find('[type = "submit"]').find(".animation-sending").empty();
            $form.removeClass('disabled').find('[type = "submit"]').prop('disabled', false);
            var func;
            if (data.status == 'success') {
                func = $form.data('success');
                if(func == "reload_page"){
                    window[func](data);
                }else{
                    window[func]($form, data);
                }
            }
            else {
                if (data.status == 'exception') {
                    alert(data.reason);
                }
                else if (data.status == 'error') {
                    func = $form.data('error');
                    window[func]($form, data);
                }
                else if($form.data('failed')) {
                    func = $form.data('failed');
                    window[func]($form, data);
                } else {
                    alert(data.msg);
                }
            }

        }).fail(function (data, textStatus) {
            $form.find('[type = "submit"]').find(".animation-sending").empty();
            $form.removeClass('disabled').find('[type = "submit"]').prop('disabled', false);
            //בקשה שבוטלה כי נשלחה שמירה חדשה במקומה (xhr.abort למעלה) - אין מה להודיע
            if (textStatus === 'abort') {
                return;
            }
            alert(ajax_fail_message(data, 'השמירה'));
        });
    })
    jQuery('.input-label:has(.open-file-uploader)').find(".remove-file").click(function (e) {
        var field =  jQuery(this.closest(".input-label"));

        field.find("input[type=hidden]").val("");
        field.find("a").attr("href","");
        field.find("a").html("");
        if(field.find(".open-file-uploader").hasClass("product-image")) {
            jQuery(".protuct-image").attr("src", "");
            jQuery(".protuct-image").addClass("hidden");
        }
        field.find(".remove-file").addClass("hidden");
    });

    jQuery('.open-file-uploader').click(function (e) {
        var field =  jQuery(this.closest(".input-label"));

        e.preventDefault();
        var image = wp.media({
            title: 'בחר קובץ',
            multiple: false
        }).open()
            .on('select', function(e){
                var uploaded_image = image.state().get('selection').first();
                field.find("input[type=hidden]").val(uploaded_image.id);
                field.find("a").attr("href",uploaded_image.attributes.url);
                field.find("a").html(uploaded_image.attributes.filename);
                field.find(".remove-file").removeClass("hidden");
                if(field.find("input[type=hidden]").attr("name") == "image_id") {
                    jQuery(".protuct-image").attr("src", uploaded_image.attributes.url);
                    jQuery(".protuct-image").removeClass("hidden");
                }
            });
        //mediaFrame.open();

    });

    jQuery('ul.tables-list li').click(function () {
        jQuery(this).parent().children().removeClass("selected");
        jQuery(this).addClass("selected");
        getTableAjaxData(null,{tableName:jQuery(this).data("list-name")});
    });

    jQuery('[data-view]').click(function () {
        var postData = [
            {name: "action", value: "update_user_meta_value"},
            {name: "meta_key", value: "products_view" },
            {name: "meta_value", value: jQuery(this).data("view")},
        ];
        call_ajax_function(postData,"reload_page");
    });

    jQuery('#search').on('input', function() {
        var text = jQuery(this).val();

        if((jQuery('.grid-display').length)){
            searchElements(text, ".product",".product-name");
        }
        else{
            searchElements(text, "tr:not(:first)","td");
        }
    });

    jQuery(".status-options .ellipse").click(function () {

        var ellipse = jQuery(this);
        if(ellipse.hasClass("readonly")){
            return ;
        }
        var currentChooser = ellipse.closest(".status-options");
        var input = currentChooser.find("input");

        if(!ellipse.hasClass("un-value")){//היה בחור ורצים לבטל הבחירה
            ellipse.addClass("un-value");
            input.val("").trigger("change");
        }
        else{//רוצים לבחור את מי שלחצתי עכשיו
            currentChooser.find(".ellipse").addClass("un-value");
            ellipse.removeClass("un-value");
            input.val(ellipse.data("value")).trigger("change");
        }
        jQuery(".status-options .ellipse.un-value").on("mouseover",function (){
            jQuery(this).addClass("un-value-over");
        }).on("mouseout",function (){
            jQuery(this).removeClass("un-value-over");
        })
    })

    jQuery(".status-options .ellipse.un-value").on("mouseover",function (){
        jQuery(this).addClass("un-value-over");
    }).on("mouseout",function (){
        jQuery(this).removeClass("un-value-over");
    })


    //צ'אט משימה: Enter שולח, Shift+Enter יורד שורה, התיבה גדלה לפי הטקסט
    jQuery( "#newChat" ).on("input",function(){
        resizeChatInput();
    }).on("keydown",function(event){
        if(event.key === "Enter" && !event.shiftKey && !event.originalEvent.isComposing){
            event.preventDefault();
            sendChatMessage();
        }
    })

    jQuery( ".order-confirmation" ).on("click",function(event){
        confirmOrder(jQuery(this));
    })

    jQuery('#accept_process_modal').on('hide.bs.modal', function (e) {
        jQuery('.site_form').find('[type = "radio"], [type = "checkbox"]').prop('checked', false);
        jQuery('.site_form').find('input, select').not(dont_reset_val).val('');
    });

    jQuery('#edit-list').on('show.bs.modal', function (e) {
        var btn = jQuery(e.relatedTarget), comboListName,html='', tr,rowData=[];

        var listName= "",title="";
        if(window.location.pathname.includes('single')){
            listName = btn.data("list-name");
            var postData = [
                {name: "action", value: "get_table_properties"},
                {name: "table_name", value: listName},
            ];
            call_ajax_function(postData, "fill_modal_table_properties");


            title = btn.closest("div").find("label").html();
        }
        else{
            listName = jQuery("ul.tables-list li.selected").data("list-name");
            title = jQuery("ul.tables-list li.selected").html();
        }

        jQuery('#edit-list .modal-body').addClass(listName)

        jQuery("#edit-list input[name=table_name]").val(listName);
        jQuery("#edit-list .modal-title").text(title);
        if(window.location.pathname.includes('single')){//הוספת עיר בתוך עמוד לקוח
            // html = '<span class="input-label flex-display align-center">' +
            //     ' <label class="bold" for="text">' + btn.data("single") + ':</label>'+
            //     '<input type="text" id="text" name="text"  class="font-17 grow"' +
            //     '</span>';
        }
        else {
            if (btn.data("action") == "edit") {
                tr = btn.parent().parent();
                jQuery('.list-table tbody tr').removeClass("current");
                tr.addClass("current");
                rowData = jQuery.map(jQuery(tr).find('td:not(.td-action)'), function (td) {
                    return jQuery(td).html();
                });
                jQuery('#edit-list input[name=id]').val(tr.data("id"));
            }

            jQuery('table.list-table tr:first-child th:not(.no-sort)').each(function (k, th) {
                th = jQuery(th)
                var columnName = th.data("column-name");
                var columnType = th.data("column-type") ?? "text";
                var comboListName = th.data("table");
                var columnTitle = th.text()
                var columnOptions = th.data("column-options")
                html += setModalInputs(columnName, columnType, columnTitle, comboListName, columnOptions, rowData.length > 0 ? rowData[k] : null)
            });

            jQuery('#edit-list .modal-body').empty();
            jQuery('#edit-list .modal-body').append(html);
        }
        $.each(jQuery('#edit-list .modal-body').find("select"),function (){
            var select = jQuery(this)
            select.on("change",function () {
                var selectName = select.attr("name").replace("_id","");
                var onSelect_func_name = "onSelect" +  selectName[0].toUpperCase() + selectName.slice(1);
                if (typeof window[onSelect_func_name] === "function") {
                    window[onSelect_func_name](select.val());
                }
            })
        })
    });
    jQuery('#edit-list').on('shown.bs.modal', function () {
        jQuery('#edit-list .modal-body input:first-child').focus();
    })


    jQuery('#bout-massage').on('hide.bs.modal', function (e,a) {
        jQuery(this).find('button.ajax-button').addClass("hidden");
        jQuery(this).find('button[type=submit]').show();
        jQuery(this).find('[name="remove"]').val(0);
    });

    jQuery("#bout-massage button.ajax-button").click(function (){
        //לקחת את הפונקציה של האז'אקס
        var postData = [
            {name: "action", value: jQuery("#bout-massage").find('[name="form_func"]').val()},
            {name: "id", value: jQuery("#bout-massage").find('[name="id"]').val()},
        ];
        call_ajax_function(postData);
        closeModal()
    })

    jQuery('#bout-massage').on('show.bs.modal', function (e) {
        //action = remove
        var title,body;
        var btn = jQuery(e.relatedTarget);
        if(btn.data("ajax_func")){
            title = btn.text().trim();
            jQuery(this).find('button.ajax-button').removeClass("hidden");
            jQuery(this).find('button[type=submit]').hide();
            body = btn.data("text");
            jQuery(this).find('[name="form_func"]').val(btn.data("ajax_func"));
            jQuery(this).find('[name="id"]').val(btn.closest("tr").data("id"));
        }
        else {
            var subject = getParameterByName("subject");

            var single = jQuery("body").find("section").data("single");
            title = jQuery("body").find(".page-title").html()
            var class_table = subject == "lists" ? "list-table" : "archive-table";

            if (subject == "lists") {
                subject = jQuery("ul.tables-list li.selected").data("list-name");
                title = jQuery("ul.tables-list li.selected").html();
                //single = jQuery(".list-table .tr-head th:first-child").html();
            }

            if (getParameterByName("action") == "edit") {
                id = getParameterByName("id");
            } else if (btn.is('a')) {
                var tr = btn.parent().parent();
                id = tr.data("id");
                jQuery('.' + class_table + ' tbody tr').removeClass("current");
                //".list-table .tr-head th:first-child"
            //.children("td").not(".myClass").first();
                single = single +" "+ tr.children("td").not(".td-action").first().html();

               // single = single +" "+ jQuery('.' + class_table + ' tbody tr td:not(.td-action):first-child').html();
                tr.addClass("current");
            }

            jQuery(this).find('[name="remove"]').val(1);
            jQuery(this).find('[name="form_func"]').val("save_single_data");
            jQuery(this).find('[name="table_name"]').val(subject);


            jQuery(this).find('[name="id"]').val(id);
            body = "האם אתה מאשר למחוק את ה" + single + "?";
        }

        jQuery("#bout-massage .modal-title").html(title);
        jQuery("#bout-massage .modal-body").html(body);

        //מחיקת לקוח שיש לו חשבוניות בגביה - שואלים אם למחוק גם אותן (ברירת המחדל: להשאיר)
        if (!btn.data("ajax_func") && subject == "clients" && id) {
            add_client_collection_question(id);
        }


    });

    if(currentUrl.includes('single') && subjectPage == "specials"){
        singleSpecialsPage();
    }
})

// חלונית הסבר ליד שדה עם data-note - מוצגת במעבר עכבר או כשהשדה בפוקוס
jQuery(function () {
    var $popup = jQuery('<div class="field-note-popup"></div>').appendTo('body');

    function showNote(input) {
        var rect = input.getBoundingClientRect();
        $popup.text(jQuery(input).data('note')).show();
        var width = $popup.outerWidth();
        var left = rect.left - width - 10; // משמאל לשדה
        var top = rect.top;
        if (left < 10) { // אין מקום משמאל - מתחת לשדה
            left = Math.max(10, rect.right - width);
            top = rect.bottom + 6;
        }
        $popup.css({left: left, top: top});
    }

    jQuery(document)
        .on('mouseenter focus', 'input[data-note]', function () { showNote(this); })
        .on('mouseleave', 'input[data-note]', function () {
            if (document.activeElement !== this) $popup.hide();
        })
        .on('blur', 'input[data-note]', function () { $popup.hide(); });

    // שדה באנגלית בלבד (שם משתמש) - מוחקים תווים אחרים ומציגים את ההסבר
    jQuery(document).on('input', 'input[data-latin-only]', function () {
        var clean = this.value.replace(/[^A-Za-z0-9._@-]/g, '');
        if (clean !== this.value) {
            this.value = clean;
            showNote(this);
        }
    });

    // בגלילה המיקום משתנה - מסתירים
    window.addEventListener('scroll', function () { $popup.hide(); }, true);
});

// בטופס סוכן הסיסמה אינה חובה - השרת דורש אותה רק כשהמייל כבר תפוס
function isAgentForm(element){
    return jQuery(element).closest("form").find('input[name="table_name"]').val() == "agents";
}

//בחלון מחיקת לקוח: אם יש לו חשבוניות בגביה - בחירה אם להשאיר אותן או למחוק אותן יחד עם הלקוח.
//השדה delete_collection נשלח עם טופס המחיקה (save_single_data)
function add_client_collection_question(client_id) {
    var modal = jQuery("#bout-massage");
    var body = modal.find(".modal-body");
    jQuery.ajax({
        url: "/wp-admin/admin-ajax.php",
        data: {action: "client_collection_count", client_id: client_id},
        dataType: 'json',
        method: 'POST'
    }).done(function (result) {
        //החלון כבר נסגר, או נפתח בינתיים למחיקה של לקוח אחר
        if (!modal.hasClass("show") || String(modal.find('[name="id"]').val()) !== String(client_id)) {
            return;
        }
        var count = parseInt(result && result.count, 10) || 0;
        if (count <= 0) {
            return;
        }
        body.find(".client-collection-question").remove();
        body.append(
            '<div class="client-collection-question">' +
                '<div class="bold">ללקוח יש ' + count + ' חשבוניות בגביה. מה לעשות בהן?</div>' +
                '<label><input type="radio" name="delete_collection" value="0" checked> להשאיר את החשבוניות</label>' +
                '<label><input type="radio" name="delete_collection" value="1"> למחוק את החשבוניות יחד עם הלקוח</label>' +
            '</div>'
        );
    });
}

function removeRowSuccess(form,result){
    var currentUrl = window.location.pathname;
    if (currentUrl.includes('archive')) {
        var tr = jQuery(".archive-table tr[data-id=" + result.id + "]");
        tr.remove();
    }
    else if(currentUrl.includes("manage-lists")){
        var tr = jQuery(".list-table tr[data-id=" + result.id + "]");
        tr.remove();
    }
    else{
        //מעבר לעמוד הקודם - ההודעה תוצג אחרי הטעינה
        if(result.message) {
            sessionStorage.setItem('slider_message', result.message);
        }
        window.location.href =jQuery("input[name=previous_page]").val();
        closeModal();
        return;
    }
    closeModal();
    show_slider_message(result.message);
}

var chatSending = false;

function sendChatMessage(){
    var text = jQuery.trim(jQuery("#newChat").val() || "");
    if(chatSending || text.length < 1){
        return;
    }
    chatSending = true;
    var postData = [
        {name: "action", value: "new_chat_ajax"},
        {name: "text", value: text},
        {name: "task_id", value: getParameterByName("id")},
    ];
    jQuery.ajax({
        url: "/wp-admin/admin-ajax.php",
        data: postData,
        dataType: 'json',
        method: 'POST'
    }).done(function (result) {
        if(result.message){
            show_slider_message(result.message);
        }
        onAddChat(result);
    }).fail(function (data) {
        chatSending = false;
        alert(ajax_fail_message(data, 'שליחת ההודעה'));//הטקסט נשאר בתיבה
    });
}

//גובה תיבת ההודעה לפי הטקסט (עד הגובה המקסימלי ב-CSS, משם גלילה)
function resizeChatInput(){
    var box = document.getElementById("newChat");
    if(!box){
        return;
    }
    box.style.height = "auto";
    var maxHeight = parseFloat(window.getComputedStyle(box).maxHeight) || Infinity;
    box.style.height = Math.min(box.scrollHeight, maxHeight) + "px";
    box.style.overflowY = box.scrollHeight > maxHeight ? "auto" : "hidden";
}

//גלילת הצ'אט להודעה האחרונה
function scrollChatToBottom(){
    var chatList = jQuery(".chat-list");
    if (chatList.length) {
        chatList.scrollTop(chatList[0].scrollHeight);
    }
}

//טקסט ההודעה כ-HTML בטוח, עם ירידות השורה
function chatTextHtml(text){
    return jQuery("<div>").text(text == null ? "" : String(text)).html().replace(/\r?\n/g, "<br>");
}

function onAddChat(result){
    var chatList = jQuery(".chat-list");
    var add_message = result.add_message;
    var added = false;

    jQuery.each(result.rows,function (){
        var row = this;

        if(add_message){
            var result = jQuery.grep(jQuery(".chat-list .input-label"), function (mess) {
                return jQuery(mess).data("id") == row.id
            });
            if (result.length > 0) {
                return ;
            }
        }

        //התאריך מגיע כ-"Y-m-d H:i:s" - מוצג כמו בטעינת העמוד: d/m/y ומתחת H:i
        var parts = String(row.date).split(/[- :]/),
            date = '<div>' + parts[2] + '/' + parts[1] + '/' + String(parts[0]).slice(-2) + '</div>' +
                   '<div>' + parts[3] + ':' + parts[4] + '</div>';

        var message = '<div class="input-label flex-display space-between" data-id="'+row.id+'">'+
            '<div class="part-20">'+row.logo+'</div>'+
            '<div class="text part-50 text-center">'+chatTextHtml(row.text)+'</div>'+
            '<div class="date text-left part-20 font-12">'+date+'</div></div>';

        chatList.append(jQuery(message));
        added = true;
    })

    if (added) {
        scrollChatToBottom();
    }

    //מנקים את התיבה רק אחרי שליחה שהצליחה - לא ברענון האוטומטי (שהיה מוחק טקסט באמצע הקלדה)
    if(result.sent !== undefined) {
        chatSending = false;
    }
    if(result.sent) {
        jQuery("#newChat").val("");
        resizeChatInput();
    }
}

function searchElements(text,selector,searchSelector){

    jQuery(selector).show();
    //const url = new URL(jQuery(".export-link").attr("href"));
    var ids = [];
    if(text.length > 0) {
        jQuery.each(jQuery(selector), function (k) {
            var product = jQuery(this);
            if (product.find(searchSelector+':contains(' + text + ')').length) {
                product.show();
                ids.push(product.data("id"));
            } else {
                product.hide();
            }
        })
    }
    jQuery('.export-link').each(function() {
        let url = new URL(this.href);
        if(text.length > 0) {
            url.searchParams.set('ids', ids);
        }
        else{
            url.searchParams.delete('ids');
        }
        this.href = url.toString();
    });
    //jQuery(".export-link").attr("href",url.toString());
}

function reload_page(data){
    //הודעה מהשמירה (למשל "נוסף סוכן חדש") - מוצגת אחרי טעינת העמוד הבא
    if(data.message) {
        sessionStorage.setItem('slider_message', data.message);
    }
    if(data.redirect) {
        window.location.href = data.redirect;
    }
    else{
        location.reload();
    }
}
function show_error_messages($form, data){
    jQuery($form).find('#form_error_msgs_container').html(data.msg);
    jQuery($form).find('#form_error_msgs_container').addClass("margin-bottom-20");

}

//שכחתי סיסמא - אחרי השליחה מסתירים את הטופס ומציגים רק את ההודעה
function forgot_password_success($form, data){
    $form.addClass('d-none');
    $form.next('.success_msg_of_form').removeClass('d-none');
}

function forgot_password_failed($form, data){
    $form.find('.forgot-password-fields').addClass('d-none');
    show_error_messages($form, data);
    $form.find('.forgot-password-retry').removeClass('d-none');
}
function closePopup(){
    jQuery('html').removeClass('popup_open');
}

function openPopup(name, title){
    jQuery('html').addClass('popup_open');
    //jQuery('.popup_page_overlay').find('form').addClass("hide");
    //jQuery('.popup_page_overlay').find('form.'+name+'-popup').removeClass("hide");

}
function forgot_password_state(data){
    jQuery('#login_form').hide();
    jQuery('.forgot-password-form').removeClass('d-none');

}

var sliderMessageTimer;

function hide_slider_message() {
    clearTimeout(sliderMessageTimer);
    jQuery(".slider-message").stop(true).animate({
        top: "-200px",
        opacity: 0
    }, 500, function () {
        jQuery(this).hide();
    });
}

//לחיצה על ההודעה סוגרת אותה מיד (delegated - עובד גם אם הסקריפט נטען לפני האלמנט)
jQuery(document).on('click', '.slider-message', hide_slider_message);

function show_slider_message(text) {
    if(text) {
        var messageElement = jQuery(".slider-message");
        clearTimeout(sliderMessageTimer);
        messageElement.find(".text").html(text);
        messageElement
            .attr("title", "לחיצה לסגירה")
            .css({
                display: "block",
                top: "-200px",
                opacity: 0,
                cursor: "pointer"
            })
            .stop(true)
            .animate({
                top: "45%",
                opacity: 0.95
            }, 1000);

        //זמן התצוגה לפי אורך הטקסט: 4 שניות + 120ms לכל תו, לפחות 5 ולכל היותר 30 שניות
        var length = messageElement.find(".text").text().length;
        var duration = Math.min(Math.max(4000 + length * 120, 5000), 30000);
        sliderMessageTimer = setTimeout(hide_slider_message, duration);
    }
}

function call_ajax_function(postData,func) {

    xhr = jQuery.ajax({
        url: "/wp-admin/admin-ajax.php",
        data: postData,
        dataType: 'json',
        method: 'POST'
    }).done(function (result) {
        if(result.message){
            show_slider_message(result.message);
        }
        //window[func]($form, data);
        if(func) {
            window[func](result);
        }
    }).fail(function (data, textStatus) {
        if (textStatus === 'abort') {
            return;
        }
        alert(ajax_fail_message(data, 'הפעולה'));
    });
}

//הודעה למשתמש כשבקשת ajax נכשלה.
//כשתהליך ה-PHP בשרת נופל (503 וכדומה) חוזר דף HTML של חברת האחסון - מציגים במקומו הודעה ברורה.
//טקסט קצר מהשרת (למשל שגיאת PHP) מוצג כמו שהוא, כדי שאפשר יהיה לדווח עליו
function ajax_fail_message(xhr, what) {
    var text = (xhr.responseText || '').trim();
    var is_html_page = /^(<!doctype|<html)/i.test(text);
    if (xhr.status >= 500 || is_html_page) {
        return what + ' לא הושלמה בגלל תקלה זמנית בשרת.\nיש לנסות שוב בעוד רגע. אם הבעיה חוזרת, יש לפנות למנהל המערכת.';
    }
    if (xhr.status === 0) {
        return what + ' לא הושלמה - אין חיבור לשרת. יש לבדוק את החיבור לאינטרנט ולנסות שוב.';
    }
    if (text) {
        return text;
    }
    return what + ' נכשלה. יש לנסות שוב.';
}

function onchangeSelect(e,element,value){
    if(jQuery(element).hasClass("city_id") && !jQuery("select[name=agent_id]").val() ) {
        var selectedOption = jQuery(element).find('option:selected');
        var value = selectedOption.val();
        var extraData = selectedOption.data('field');

        var postData = [
            extraData ? {name: "filter", value: "work_area_id in(3, " + extraData+")"} : {},
            {name: "action", value: "get_list_ajax"},
            {name: "table_name", value: "agents"},
        ];
        call_ajax_function(postData, "fillAgentsSelect");
    }
}

function fillAgentsSelect(result){
    var options = result.options;
    var select = jQuery("select[name=agent_id]");
    select.children().remove();
    select.append(result.options);
}

function fillListTable(result){
    if(result.tableData) {
        jQuery(".list-area").html(result.tableData);
        jQuery(".page-title").html(result.options.title);
        jQuery("section.page").attr("data-single", result.options.single);
        show_tooltip();
        startingDataTable();
    }
    else if(result.options){
        var tableName = result.tableName;
        var selector =  jQuery('a[data-list-name='+tableName+']').prev();
        selector.children().remove();
        selector.append(result.options);
        var id =  jQuery('a[data-list-name='+tableName+']').data("insert-id");
        selector.val(id);
    }
    else{
        jQuery(".list-table").html("");
    }
}

//הבקשה של השמירה האוטומטית - משתנה נפרד מ-xhr, כדי ששמירה ידנית או בקשה אחרת לא יבטלו אותה, וכדי לדעת אם היא עדיין רצה
var orderAutoSaveXhr = null;
//ההזמנה נשלחה לאישור - לא שומרים יותר אוטומטית
var orderConfirmed = false;

function isOrderAutoSaving() {
    return orderAutoSaveXhr !== null && orderAutoSaveXhr.readyState != 4;
}

//רק טופס ההזמנה - כמו כפתור "שמור". בעבר נשלחו כל הטפסים בדף, וכשחלונית המחיקה הייתה פתוחה נשלח גם remove=1 וההזמנה נמחקה
function getOrderForm() {
    return jQuery('input[name=table_name][value=orders]').closest('form');
}

function automaticOrderSaving(){
    //חלונית פתוחה (מחיקה, תשלום וכו') - לא שומרים עכשיו; השינוי יישמר בפעם הבאה אחרי שהחלונית נסגרת
    if (jQuery('.modal.show').length > 0) {
        return;
    }
    var $form = getOrderForm();
    //שמירה אחת בכל רגע: שמירה אוטומטית קודמת עוד לא חזרה, או שמירה ידנית באמצע (הטופס מסומן disabled בזמן השליחה).
    //שתי שמירות במקביל שולחות את אותן שורות חדשות - והן נשמרות פעמיים
    if (isOrderAutoSaving() || $form.hasClass('disabled') || orderConfirmed) {
        return;
    }

    if (jQuery('input[name=dirty]').val() == "1" && jQuery('input[name=order_date]').val()
        && jQuery('.grid-display select[name=client_id]').val()) {

        //גם שורות שמוסתרות בחיפוש/סינון
        var inputs = orderRows().find('td.count input');
        var count = jQuery.grep(inputs, function (input, k) {
            return jQuery(input).val() > 0;
        })
        if (count.length > 0) {
            if (!$form.valid()) {
                return;
            }
            jQuery('input[name=dirty]').val("0");
            filterOrderProdoctsRowsToSave();

            //שמירה אוטומטית לעולם לא מוחקת
            //כולל שורות מוצרים שמוסתרות בחיפוש/סינון - הן לא בטופס שבדף
            var formData = jQuery.grep($form.serializeArray().concat(hiddenOrderRowsFields()), function (field) {
                return field.name !== "remove";
            });

            formData.push({
                name: "action",
                value: "send_site_forms"
            });

            //בזמן השמירה - "שומר...", ובסיום מוחלף ב"נשמרה בשעה" או בשורת הכישלון
            jQuery(".saving-automatic").text("שומר...");
            orderAutoSaveXhr = jQuery.ajax({
                url: "/wp-admin/admin-ajax.php",
                data: formData,
                dataType: 'json',
                method: 'POST'
            }).done(function (result) {
                //הצלחה רק כשהשרת אישר - "נכשל" מהשרת (למשל טרנזקציה שבוטלה) לא מוצג כשמירה
                if (result && result.status == "success") {
                    if (result.message) {
                        show_slider_message(result.message);
                    }
                    automaticOrderSavingSuccess(result);
                }
                else {
                    automaticOrderSavingFailed(result && result.msg);
                }
            }).fail(function () {
                automaticOrderSavingFailed();
            });
        }
    }
}

//"אישור הזמנה" - קודם שומרים את מה שלא נשמר (ומחכים לשמירה אוטומטית שרצה), ורק אחרי שהשמירה הצליחה מאשרים.
//בעבר האישור שלח את הנתונים השמורים בלבד, ושינוי מהשניות האחרונות לא נכנס ל-PDF ולהזמנות הרכש
function saveOrderBeforeConfirm() {
    var deferred = jQuery.Deferred();

    function step(attempted) {
        if (isOrderAutoSaving()) {
            orderAutoSaveXhr.always(function () { step(attempted); });
            return;
        }
        if (jQuery('input[name=dirty]').val() != "1") {
            deferred.resolve();
            return;
        }
        //כבר ניסינו לשמור ועדיין יש שינוי שלא נשמר (השמירה נכשלה) - לא מאשרים
        if (attempted) {
            deferred.reject();
            return;
        }
        automaticOrderSaving();
        if (isOrderAutoSaving()) {
            orderAutoSaveXhr.always(function () { step(true); });
        } else {
            //השמירה לא יצאה (שדה חובה חסר, אין מוצרים וכו')
            deferred.reject();
        }
    }

    step(false);
    return deferred.promise();
}

function confirmOrder($button) {
    if ($button.prop('disabled')) {
        return;
    }
    $button.prop('disabled', true);

    saveOrderBeforeConfirm().done(function () {
        //מכאן אין יותר שמירה אוטומטית - שינוי אחרי האישור לא יגיע לספקים (חוזר אם האישור נכשל)
        orderConfirmed = true;
        jQuery.ajax({
            url: "/wp-admin/admin-ajax.php",
            data: [
                {name: "action", value: "on_order_confirmation"},
                //מהטופס ולא מהכתובת - בהזמנה חדשה המספר נכנס לטופס אחרי השמירה הראשונה
                {name: "order_id", value: jQuery("input.orders_id[name=id]").val()},
                {name: "client_id", value: getSelectClientId().val()}
            ],
            dataType: 'json',
            method: 'POST'
        }).done(function (result) {
            if (result && result.message) {
                show_slider_message(result.message);
            }
            if (!result || result.status == "failed") {
                orderConfirmed = false;
                $button.prop('disabled', false);
            }
            onOrderConfirmation(result);
        }).fail(function (data) {
            orderConfirmed = false;
            $button.prop('disabled', false);
            alert(ajax_fail_message(data, 'אישור ההזמנה'));
        });
    }).fail(function () {
        $button.prop('disabled', false);
        alert('ההזמנה לא אושרה כי השינויים האחרונים לא נשמרו.\nיש לבדוק את ההזמנה ולנסות שוב.');
    });
}

//השמירה האוטומטית נכשלה: מסמנים שוב שיש שינוי, כדי שתהיה עוד שמירה בעוד 12 שניות,
//ומציגים שורה אדומה במקום "נשמרה בשעה" (בלי חלונית קופצת כל 12 שניות)
function automaticOrderSavingFailed(msg) {
    jQuery('input[name=dirty]').val("1");
    var time = new Date().toLocaleTimeString('he-IL', {hour: '2-digit', minute: '2-digit', hour12: false});
    var text = "השמירה האוטומטית נכשלה (" + time + ") - ננסה שוב בעוד רגע";
    if (msg) {
        text += ": " + jQuery('<div>').html(msg).text();
    }
    jQuery(".saving-automatic").html(jQuery('<span class="saving-failed">').text(text));
}
function fill_modal_list(result){
    var selector =result.selector || result.tableName.slice(0, -1)+ "_id";
    if(result.options) {
        jQuery("#edit-list .modal-body select[name=" + selector +"]").eq(0).html(result.options);
    }
}

function singleSpecialsPage(){    //מבצעים

    jQuery('.page.single .grid-display ').append('<div class="type-3 hidden" >מ-4 ארגזים ומעלה (ביחד מהמוצרים במבצע): על כל ארגז של 12 בקבוקים - בקבוק אחד מתנה (מתוך ההזמנה)</div>');
    jQuery('.page.single input[name=discount]').closest("div").after('<div class="type-2 hidden stretch" >או</div>')
    //מבצע מחיר לפי כמות: המחיר הרגיל של המוצר שנבחר, ומחיר המבצע לארגז
    //(המחיר הרגיל - שורה שלמה; המקום שלו בטופס נקבע ב-onSelectType)
    jQuery('.page.single select[name=product_get]').closest("div").after('<div class="type-4 hidden stretch special-regular-price bold"></div>');
    jQuery('.page.single input[name=special_price]').closest("div").after('<div class="type-4 hidden special-box-price"></div>');
    jQuery('.page.single input[name=special_price]').on("keyup change", showSpecialBoxPrice);
    //המקום המקורי של השדות שמבצע מחיר לפי כמות מסדר אחרת - בשאר הסוגים הם חוזרים לכאן (onSelectType)
    jQuery.each(specialQuantityFields(), function (name, field) {
        field.before('<span class="hidden field-place-' + name + '"></span>');
    });
    //הספק מתחיל שורה חדשה בטופס (בכל סוגי המבצעים); הלחצנים ארגזים/בקבוקים צמודים זה לזה (style.css)
    jQuery('.page.single select[name=supplier_id]').closest(".input-label").addClass("new-grid-row");
    jQuery('.page.single input[name=buy_unit]').closest(".status-options").addClass("buy-unit-options");

    //תיאור המבצע מוצג גם בכותרת העמוד, תוך כדי הקלדה
    var titleDescript = jQuery('<span class="font-30 bold special-title-descript"></span>');
    jQuery('.page.single .title-page > span').first().after(titleDescript);
    var descriptInput = jQuery('.page.single input[name=descript]');
    function showDescriptInTitle() {
        var descript = jQuery.trim(descriptInput.val() || "");
        titleDescript.text(descript ? " - " + descript : "");
    }
    descriptInput.on("input change", showDescriptInTitle);
    showDescriptInTitle();

    //onSelectType טוען גם את מוצרי הספק (onSelectSupplier)
    var selectedOption = jQuery(".page.single select[name=type]").find('option:selected');
    onSelectType(selectedOption.val());

    $.each(jQuery('.page.single').find("select"),function (){
        var select = jQuery(this)
        select.on("change",function () {
            var selectName = select.attr("name").replace("_id","");
            var onSelect_func_name = "onSelect" +  selectName[0].toUpperCase() + selectName.slice(1);
            if (typeof window[onSelect_func_name] === "function") {
                window[onSelect_func_name](select.val());
            }
        })
    })

}

function onSelectSupplier(supplier_id){
    if(supplier_id) {
        var products = jQuery("input[name=products_buy]").val();
        var productsFilter = "supplier_id = " + parseInt(supplier_id);
        if (jQuery(".page.single select[name=type]").val() == "3") {//11+1 - רק מוצרים של 12 בקבוקים בארגז
            productsFilter += " AND units_in_box = 12";
        }

        var postData = [
            {name: "action", value: "get_list_ajax"},
            {name: "table_name", value: "products"},
            {name: "selector", value: "products_buy"},
            {name: "format", value: "checkboxes"},
            {name: "selected_value", value: products},
            {name: "filter", value: productsFilter}
        ];
        call_ajax_function(postData, "fill_special_products");

        var postData = [
            {name: "action", value: "get_list_ajax"},
            {name: "table_name", value: "products"},
            {name: "selector", value: "product_get"},
            {name: "selected_value", value: jQuery("select[name=product_get]").val()},
            {name: "filter", value: "supplier_id = " + supplier_id}
        ];
        call_ajax_function(postData, "fill_special_products");
    }
    else {//ספק נמחק מהבחירה - אין מוצרים להציג
        jQuery(".page.single input[name=products_buy]").closest('div').find(".checkboxes").remove();
        jQuery(".page.single input[name=products_buy]").val("");
    }
}

function fill_special_products(result){
    if(result.options) {
        jQuery(".page.single select[name=" + result.selector +"]").eq(0).html(result.options);
        if (result.selector == "product_get") {//החלפת ספק - המוצר שנבחר (והמחיר שלו) יכול להשתנות
            onSelectProduct_get(jQuery(".page.single select[name=product_get]").val());
        }
    }
    else if(result.checkboxes){
        //החלפת ספק - הרשימה של הספק הקודם מוחלפת, לא מתווספת אליה
        var productsContainer = jQuery(".page.single [name="+result.selector+"]").closest('div');
        productsContainer.find(".checkboxes").remove();
        productsContainer.append(result.checkboxes);
        //אפשרות ראשונה ברשימה: "כל המוצרים של הספק" = אף מוצר לא מסומן (בלי name - לא נשלחת בשמירה)
        productsContainer.find(".checkboxes").prepend(
            '<div class="flex-display align-center all-supplier-products">' +
            '<input class="pointer" type="checkbox" id="all-supplier-products">' +
            '<label class="pointer margin-before-10 bold" for="all-supplier-products">כל המוצרים של הספק</label></div>' +
            '<div class="choose-products-title bold">בחירת מוצרים:</div>');
        var productChecks = productsContainer.find('input[name="products_buy[]"]');
        var allProductsCheck = productsContainer.find('#all-supplier-products');

        //הבחירה השמורה = רק מה שמסומן ברשימה המוצגת (מוצר שסונן החוצה - ספק אחר / לא 12 בארגז - לא נשמר).
        //אין מוצר מסומן - נשמר ריק = כל המוצרים של הספק
        function saveCheckedProducts() {
            const checkedProducts = productChecks.filter(':checked').map(function () {return jQuery(this).val();}).get();
            jQuery("input[name=products_buy]").val(checkedProducts.length === 0 ? "" : JSON.stringify(checkedProducts));
            allProductsCheck.prop('checked', checkedProducts.length === 0);
        }
        saveCheckedProducts();

        productChecks.on("change", saveCheckedProducts);
        allProductsCheck.on("change", function () {
            //סימון "כל המוצרים" מנקה את המוצרים שנבחרו. ביטול הסימון בלי לבחור מוצר - נשאר מסומן (אין מצב של "אף מוצר")
            productChecks.prop('checked', false);
            saveCheckedProducts();
        });
    }
}

function onSelectType(type_id){
    jQuery('.page.single input[name=price_more]').closest("div").addClass("hidden");
    jQuery('.page.single input[name=discount]').closest("div").addClass("hidden");
    jQuery('.page.single input[name=buy]').closest("div").addClass("hidden");
    jQuery('.page.single input[name=products_buy]').closest("div").addClass("hidden");
    jQuery('.page.single input[name=get]').closest("div").addClass("hidden");
    jQuery('.page.single select[name=product_get]').closest("div").addClass("hidden");
    jQuery('.page.single .type-3').addClass("hidden");
    jQuery('.page.single .type-2').addClass("hidden");
    jQuery('.page.single input[name=buy_unit]').closest(".input-label").addClass("hidden");
    jQuery('.page.single input[name=special_price]').closest("div").addClass("hidden");
    jQuery('.page.single .type-4').addClass("hidden");
    //מבצע מחיר לפי כמות - הסדר: ספק ומוצר, קנה כמות ויחידת כמות (שורה), המחיר הרגיל (שורה), מחיר מבצע ומחיר לארגז.
    //בשאר הסוגים השדות חוזרים למקום המקורי ("ממוצר" ליד "קבל כמות")
    var fields = specialQuantityFields();
    if (type_id == "4") {
        var supplierDiv = jQuery('.page.single select[name=supplier_id]').closest(".input-label");
        supplierDiv.after(fields.product_get, fields.buy, fields.buy_unit, jQuery('.page.single .special-regular-price'),
            fields.special_price, jQuery('.page.single .special-box-price'));
    } else {
        jQuery.each(fields, function (name, field) {
            jQuery('.page.single .field-place-' + name).after(field);
        });
        fields.product_get.after(jQuery('.page.single .special-regular-price'));
        fields.special_price.after(jQuery('.page.single .special-box-price'));
    }
    //קנה כמות ומחיר מבצע מתחילים שורה חדשה רק במבצע הזה
    fields.buy.toggleClass("new-grid-row", type_id == "4");
    fields.special_price.toggleClass("new-grid-row", type_id == "4");
    //בכל המבצעים המוצר הוא "ממוצר" (המוצר שמקבלים), במבצע מחיר לפי כמות - המוצר שבמבצע
    var productGetLabel = jQuery('.page.single label[for=product_get]');
    if (productGetLabel.data("label") === undefined) {
        productGetLabel.data("label", productGetLabel.text());
    }
    productGetLabel.text(type_id == "4" ? "מוצר:" : productGetLabel.data("label"));

    switch (type_id){
        case "1":
            jQuery('.page.single input[name=price_more]').closest("div").addClass("hidden");
            jQuery('.page.single input[name=discount]').closest("div").addClass("hidden");
            jQuery('.page.single input[name=buy]').closest("div").removeClass("hidden");
            jQuery('.page.single input[name=products_buy]').closest("div").removeClass("hidden");
            jQuery('.page.single input[name=get]').closest("div").removeClass("hidden");
            jQuery('.page.single select[name=product_get]').closest("div").removeClass("hidden");

            break;
        case "2":
            jQuery('.page.single input[name=price_more]').closest("div").removeClass("hidden");
            jQuery('.page.single input[name=discount]').closest("div").removeClass("hidden");
            jQuery('.page.single input[name=buy]').closest("div").addClass("hidden");
            jQuery('.page.single input[name=products_buy]').closest("div").addClass("hidden");
            jQuery('.page.single input[name=get]').closest("div").removeClass("hidden");
            jQuery('.page.single select[name=product_get]').closest("div").removeClass("hidden");
            jQuery('.page.single .type-2').removeClass("hidden");
            break;
        case "3":
            jQuery('.page.single input[name=price_more]').closest("div").addClass("hidden");
            jQuery('.page.single input[name=discount]').closest("div").addClass("hidden");
            jQuery('.page.single input[name=buy]').closest("div").addClass("hidden");//11+1 - הסף קבוע (4 ארגזים)
            jQuery('.page.single input[name=products_buy]').closest("div").removeClass("hidden");
            jQuery('.page.single input[name=get]').closest("div").addClass("hidden");
            jQuery('.page.single select[name=product_get]').closest("div").addClass("hidden");
            jQuery('.page.single .type-3').removeClass("hidden");
            break;
        case "4"://מחיר מבצע לפי כמות
            jQuery('.page.single select[name=product_get]').closest("div").removeClass("hidden");
            jQuery('.page.single input[name=buy]').closest("div").removeClass("hidden");
            jQuery('.page.single input[name=buy_unit]').closest(".input-label").removeClass("hidden");
            if (!jQuery('.page.single input[name=buy_unit]').val()) {//ברירת מחדל - ארגזים, כמו בשורת הזמנה
                jQuery('.page.single input[name=buy_unit]').val("boxes").closest(".status-options").find(".ellipse[data-value=boxes]").removeClass("un-value");
            }
            jQuery('.page.single input[name=special_price]').closest("div").removeClass("hidden");
            jQuery('.page.single .type-4').removeClass("hidden");
            break;
    }
    //רשימת המוצרים תלויה בסוג המבצע (11+1 - רק 12 בקבוקים בארגז), לכן נטענת מחדש
    onSelectSupplier(jQuery(".page.single select[name=supplier_id]").val());
}

//השדות שמבצע מחיר לפי כמות מסדר בטופס בסדר משלו (onSelectType) - שם השדה: ה-div שלו בטופס
function specialQuantityFields() {
    return {
        product_get: jQuery('.page.single select[name=product_get]').closest(".input-label"),
        buy: jQuery('.page.single input[name=buy]').closest(".input-label"),
        buy_unit: jQuery('.page.single input[name=buy_unit]').closest(".input-label"),
        special_price: jQuery('.page.single input[name=special_price]').closest(".input-label"),
    };
}

//מבצע מחיר לפי כמות: המחיר הרגיל והכמות בארגז של המוצר שנבחר (נשמרים על התיבה בשביל חישוב המחיר לארגז)
var specialProductInfo = {price: null, units_in_box: 0};
function onSelectProduct_get(product_id) {
    specialProductInfo = {price: null, units_in_box: 0};
    showSpecialPrices();
    if (!product_id) {
        return;
    }
    jQuery.ajax({
        url: "/wp-admin/admin-ajax.php",
        data: {action: "get_product_price", product_id: product_id},
        dataType: 'json',
        method: 'POST'
    }).done(function (result) {
        if (jQuery(".page.single select[name=product_get]").val() != product_id) {//בינתיים נבחר מוצר אחר
            return;
        }
        specialProductInfo = result;
        showSpecialPrices();
    });
}

function formatSpecialPrice(price) {
    return "₪" + price.toLocaleString("he-IL", {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

function showSpecialPrices() {
    var regular = jQuery('.page.single .special-regular-price');
    if (specialProductInfo.price === null || specialProductInfo.price === undefined) {
        regular.text("");
    } else {
        var text = "המחיר הרגיל: " + formatSpecialPrice(specialProductInfo.price) + " לבקבוק";
        if (specialProductInfo.units_in_box > 1) {
            text += ", " + formatSpecialPrice(specialProductInfo.price * specialProductInfo.units_in_box) +
                " לארגז של " + specialProductInfo.units_in_box;
        }
        regular.text(text);
    }
    showSpecialBoxPrice();
}

function showSpecialBoxPrice() {
    var boxPrice = jQuery('.page.single .special-box-price');
    var specialPrice = parseFloat(jQuery('.page.single input[name=special_price]').autoNumeric('get'));
    if (specialPrice > 0 && specialProductInfo.units_in_box > 1) {
        boxPrice.text("מחיר המבצע לארגז של " + specialProductInfo.units_in_box + ": " +
            formatSpecialPrice(specialPrice * specialProductInfo.units_in_box));
    } else {
        boxPrice.text("");
    }
}


function getTableAjaxData(form,data) {
    var tableName=data.tableName , format = "table";
    if (window.location.pathname.includes('single')) {
        closeModal();
        jQuery("a[href=\"#edit-list\"]").data("insert-id",data.id);
        tableName=  jQuery("a[href=\"#edit-list\"]").data("list-name");
        //tableName="subjects";
        format = "options";
        //selected_value =
    } else {
        //if (jQuery(tableName).is("form")) {
            closeModal();
            var selected = jQuery("ul.tables-list li.selected")
            tableName = selected.data("list-name");
       // }
    }
    var postData = [
        {name: "format", value: format},
        {name: "action", value: "get_list_ajax"},
        {name: "table_name", value: tableName},
    ];
    call_ajax_function(postData, "fillListTable");

}
function openModal(modalId,message){
    jQuery(modalId+'.modal').modal('show');
}
function closeModal(){
    jQuery('.modal.show').modal('hide');
}
function setModalInputs (columnName,columnType,columnTitle,comboListName,columnOptions,columnData){
    var html = '';
    html += '<div class="input-label flex-display align-center '+columnName+'">' +
        ' <label class="bold" for="' + columnName + '">' + columnTitle + ':</label>';

    if (columnType == "select") {
        html += '<select id="' + columnName + '" name="' + columnName + '"  class="font-17 grow"' +
            (columnData ? ' value="' + columnData + '"' : '') + '>';
        if(comboListName ) {
            var postData = [
                {name: "action", value: "get_list_ajax"},
                {name: "selector", value: columnName},
                {name: "table_name", value: comboListName},
                {name: "selected_value", value: columnData}
            ];
            call_ajax_function(postData, "fill_modal_list");
        }
        else if (columnOptions){//הליסט לא מטבלה אלא מרשימה בקוד
            //var jsonOptions = th.data("options").replaceAll('"', "'");
            //console.log("aaaa  " + th.data("column-options"));
            //var options = th.data("column-options");
            jQuery.each(options,function (){
                var option = this;
                html += '<option value="'+option.value+'" '+(columnData ==  option.value ?  "selected" : "") +'>'+option.text+'</option>';
            })
        }
        html += '</select>';
    }
    else {
        var value = columnData ?  columnData : null;
        if(columnType == "date" && value){
            const [day, month, year] = value.split('/');
            value = `${year}-${month}-${day}`;
        }
        html += '<input type="'+columnType+'" id="' + columnName + '" name="' + columnName + '"  class="font-17 grow"' +
            (value!= null ? ' value="' + value + '"' : '') + '>';
    }
    html += '</div>';
    return html;
}

function fill_modal_table_properties(result){
    var html='';
    result.table_properties.columns.forEach(function (column) {
        html += setModalInputs(column.field_name, column.widget, column.label,column.join_table,null , null)
    });
    jQuery('#edit-list .modal-body').empty();
    jQuery('#edit-list .modal-body').append(html);
}