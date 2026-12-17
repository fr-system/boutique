
jQuery(document).ready(function($){

    jQuery(".page tr.product:not(.promo) .count span.pointer:not(.readonly)").click(function (e) {
        plusMinusCountProduct(this)
    })
    jQuery('form input').on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
        }
    });

    registerToCalculatePrice();

    jQuery("svg.file-upload").on("click",function (){
        $(this).closest('form').find('.input-label').removeClass('hidden');
        $(this).closest('form').addClass("margin-after-10");
    })
    //בכל קליטה נפתח קודם חלון התאמת העמודות (remap=1) עם הבחירות הקיימות של הספק; הקליטה עצמה רק אחרי "שמירה וקליטת הקובץ"
    jQuery("select[name=supplier_id]").on("change",function (){
        $(this).closest('form').find('input[name=remap]').val("1");
        $(this).closest('form').find('input[type=file]').val('').click();
    })

    jQuery('input[type="file"][name="bills"]').on('change', function () {
        if (this.files.length > 0) {
            $(this).closest('form').submit();
        }
    });
});

// function fillClientPriceModal(result) {
//     if (result.array.length > 0) {
//         jQuery('#update_client_price input[name=id]').val(result.array[0].id);
//         //jQuery('#update_client_price input[name=client_id]').val(result.client_id);
//         jQuery('#update_client_price input[name=client_price]').val(result.array[0].client_price);
//     }
//     else{
//         jQuery('#update_client_price input[name=id]').val("");
//         jQuery('#update_client_price input[name=client_price]').val("");
//     }
// }


function import_excel_done(form,data){
    //jQuery(".archive-table").closest(".dt-container ").remove();
    if(data.rows) {
        jQuery(".page .archive-table tbody").prepend(data.rows);
        //setDataTable();
    }
    if (data.new_clients && data.new_clients.length) {
        //נוצרו לקוחות חדשים: חלון שנשאר פתוח עם הסיכום וקישור לכרטיס של כל לקוח (במקום ההודעה שנעלמת)
        var modal = jQuery('#collection_new_clients_modal');
        modal.find('.import-summary').html(data.message);
        var list = modal.find('.new-clients-list').empty();
        jQuery.each(data.new_clients, function (i, client) {
            list.append(
                jQuery('<li>').append(
                    jQuery('<a target="_blank" class="gold underline">').attr('href', client.url).text(client.name),
                    jQuery('<span>').text(' (ח"פ ' + client.BnNumber + ')')
                )
            );
        });
        openModal('#collection_new_clients_modal');
    } else {
        show_slider_message(data.message);
    }
    //אפשר לבחור שוב את אותו קובץ (אחרת אין change בשדה הקובץ)
    form.find('input[type=file]').val('');
    form.find('input[name=remap]').val("1");
}

function choose_supplier_column_mapping(form, data){
    var modal = jQuery('#supplier_column_mapping_modal');
    //הודעות "שדה זה הוא חובה" מפתיחה קודמת של החלון לא נשארות (גם כשהבחירות של הספק כבר ממולאות).
    //לפני מילוי הערכים - כדי שהאיפוס לא ייגע בהם
    var validator = modal.data('validator');
    if (validator) {
        validator.resetForm();
    }
    modal.find('label.error').remove();
    modal.find('.error').removeClass('error');
    modal.find('input[name=supplier_id]').val(data.supplier_id);
    modal.find('.supplier-name').text(data.supplier_name || 'הספק');
    modal.find('table.excel-rows').html(data.excel_rows);
    var rowsCount = parseInt(data.rows_count, 10) || 0;
    modal.find('.excel-rows-count').text('(' + (rowsCount === 1 ? 'שורה אחת' : rowsCount + ' שורות') + ')');
    modal.find('select').html(data.columns_options);
    //בעריכה - הבחירות הקיימות של הספק
    jQuery.each(data.current_mapping || {}, function (field_name, column_index) {
        modal.find('select[name="field_name[' + field_name + ']"]').val(String(column_index));
    });
    mark_mapped_columns();

    openModal("#supplier_column_mapping_modal");
}

//בטבלת התצוגה של הקובץ: העמודות שכבר נבחרו נצבעות, ובכותרת שלהן מופיע לאיזה שדה הן נכנסות
function mark_mapped_columns() {
    var modal = jQuery('#supplier_column_mapping_modal');
    var preview = modal.find('table.excel-rows');
    preview.find('.mapped-column').removeClass('mapped-column');
    preview.find('.mapped-to').remove();
    modal.find('.mapping-card select').each(function () {
        var column = jQuery(this).val();
        var mapped = column !== '' && column !== null;
        //כרטיס של שדה שנבחרה לו עמודה מסומן (מסגרת זהב)
        jQuery(this).closest('.mapping-card').toggleClass('is-mapped', mapped);
        if (!mapped) {
            return;
        }
        var nth = parseInt(column, 10) + 1;
        preview.find('tr > :nth-child(' + nth + ')').addClass('mapped-column');
        preview.find('tr:first > :nth-child(' + nth + ')')
            .append(jQuery('<div class="mapped-to">').text('← ' + jQuery(this).data('label')));
    });
}
jQuery(document).on('change', '#supplier_column_mapping_modal .mapping-card select', mark_mapped_columns);

function import_from_xlsx(form, data){
    closeModal();
    jQuery('#importCollection input[name=remap]').val("0");
    jQuery('#importCollection').submit();
}

function filterOrderProdoctsRowsToSave() {
    //גם שורות שמוסתרות בחיפוש/סינון - הן נשלחות בשמירה (hiddenOrderRowsFields), ושורה ריקה לא צריכה להישלח
    var rows = jQuery('tr').add(orderRows()).filter(function () {
        var $row = jQuery(this);

        return jQuery.trim($row.find('td.count input').val() || '') === '' &&
            jQuery.trim($row.find('td.id input').val() || '') === '';
    });
    rows.find('td input').prop('disabled', true);
}

//מבצע 11+1 (סוג 3): כשבהזמנה יש לפחות 4 ארגזים שלמים מהמוצרים של אותו מבצע (ביחד, גם מכמה מוצרים) -
//בכל שורה בקבוק אחד מתנה על כל ארגז שלם (משלמים על 11 מתוך 12), מתוך ההזמנה. שורה שהוזמנה בבודדים לא נחשבת
const ELEVEN_PLUS_ONE_MIN_BOXES = 4;
const ELEVEN_PLUS_ONE_GROUP = 12;
var elevenPlusOneRefreshing = false;

//מבצע ה-11+1 של המוצר (null אם אין)
function getElevenPlusOnePromotion(product) {
    if (typeof promotionsByProduct === 'undefined') {//לא בעמוד הזמנה
        return null;
    }
    var product_id = parseInt(product.find(".product_id span").text() || 0);
    var byProduct = (promotionsByProduct[product_id] ?? []).find(pro => pro.type == "3");
    if (byProduct) {
        return byProduct;
    }
    //מבצע לספק בלי רשימת מוצרים - חל על כל המוצרים של הספק
    var supplier_id = parseInt(product.find(".supplier_id span").text() || 0);
    return (promotionsBySupplier[supplier_id] ?? []).find(pro => pro.type == "3") || null;
}

//ארגזים שלמים בשורה שנחשבים למבצע: מוצר של 12 בקבוקים בארגז, שהוזמן בארגזים (לא בונוס/מבצע)
function elevenPlusOneBoxes(product) {
    if (product.hasClass('bonus') || product.hasClass('promo')) {
        return 0;
    }
    if ((parseInt(product.find('.units_in_box span').text()) || 0) != ELEVEN_PLUS_ONE_GROUP) {
        return 0;
    }
    if (product.find(".order_individual input").val() != "0") {
        return 0;
    }
    return parseInt(product.find('.count input').val()) || 0;
}

//כל השורות בהזמנה של מוצרים מאותו מבצע - גם שורות שמוסתרות בחיפוש/סינון (orderRows)
function elevenPlusOneRows(promotion) {
    return orderRows().filter(function () {
        var row = jQuery(this);
        if (row.hasClass('bonus') || row.hasClass('promo')) {
            return false;
        }
        var pro = getElevenPlusOnePromotion(row);
        return pro && pro.id == promotion.id;
    });
}

//מספר הבקבוקים בהנחה בשורה לפי מבצע 11+1 (0 אם המבצע לא חל) - בלי לשנות כלום בשורה
function elevenPlusOneFreeUnits(product) {
    if (product.hasClass('bonus') || product.hasClass('promo')) {
        return 0;
    }
    var promotion = getElevenPlusOnePromotion(product);
    if (!promotion) {
        return 0;
    }
    if ((parseInt(product.find('.units_in_box span').text()) || 0) != ELEVEN_PLUS_ONE_GROUP) {//המבצע רק על מוצרים של 12 בקבוקים בארגז
        return 0;
    }
    var totalBoxes = 0;
    elevenPlusOneRows(promotion).each(function () {
        totalBoxes += elevenPlusOneBoxes(jQuery(this));
    });
    //מ-4 ארגזים ומעלה (ביחד) - בקבוק על כל ארגז שלם בשורה
    return totalBoxes >= ELEVEN_PLUS_ONE_MIN_BOXES ? elevenPlusOneBoxes(product) : 0;
}

//סימון שורה שכלולה במבצע 11+1: צבע לשורה, והערה בתחתית השורה עצמה (בתוך המסגרת) - tr::after ב-style.css
//מציג את data-gift-note. לא בתוך תא, כדי לא לשנות את רוחב העמודות. freeUnits = 0 מוריד את הסימון
function markElevenPlusOne(product, freeUnits) {
    product.toggleClass('eleven-plus-one', freeUnits > 0);
    if (freeUnits > 0) {
        product.attr('data-gift-note', freeUnits + ' בקבוקים מתנה במבצע 11+1');
    } else {
        product.removeAttr('data-gift-note');
    }
}

//בטעינת הזמנה שמורה (נקרא מ-startingDataTable ב-rivka.js) - מסמנים שורות שבהן המבצע כבר חושב. הסה"כ לא מחושב מחדש (שלא תסומן ההזמנה כשונתה),
//לכן מסמנים רק אם הסה"כ השמור באמת בלי הבקבוקים (למשל הזמנה שנשמרה לפני שהמבצע נוצר - לא תסומן)
function markSavedElevenPlusOneRows() {
    if (typeof promotionsByProduct === 'undefined') {//לא בעמוד הזמנה
        return;
    }
    orderRows().each(function () {
        var row = jQuery(this);
        var freeUnits = elevenPlusOneFreeUnits(row);
        if (freeUnits > 0) {
            var units = (parseInt(row.find('.count input').val()) || 0) * ELEVEN_PLUS_ONE_GROUP;
            var unitPrice = parseFloat(row.find('.order_price input').autoNumeric('get')) || 0;
            var total = parseFloat(row.find('.total input').autoNumeric('get')) || 0;
            if (Math.abs(unitPrice * (units - freeUnits) - total) > 0.01) {
                freeUnits = 0;
            }
        }
        markElevenPlusOne(row, freeUnits);
    });
}

//מנקה את ההנחה בשורת המוצר ומחזיר את מספר הבקבוקים לזיכוי (0 אם המבצע לא חל)
function applyElevenPlusOne(product, units) {
    var promotion = product.hasClass('bonus') || product.hasClass('promo') ? null : getElevenPlusOnePromotion(product);
    if (!promotion || (parseInt(product.find('.units_in_box span').text()) || 0) != ELEVEN_PLUS_ONE_GROUP) {
        return 0;
    }
    var rows = elevenPlusOneRows(promotion);
    var freeUnits = elevenPlusOneFreeUnits(product);
    //לא כותבים אחוז הנחה (8.33% הפריע לספק) - הבקבוקים החינמיים יורדים ישירות מהסה"כ בשורה (calculatePrice).
    //ההנחה בשורה מתאפסת גם כשהמבצע חל וגם מתחת לסף (שלא יישאר אחוז ישן מהזמנה שנשמרה קודם)
    product.find('.discount_percent input').val("");
    if (!(freeUnits > 0 && units > 0)) {
        freeUnits = 0;
    }
    //הסף משותף לכל מוצרי המבצע - שינוי בשורה אחת יכול להפעיל או לבטל את המבצע בשורות האחרות.
    //הדגל מונע לולאה: החישוב של השורות האחרות לא מחשב שוב את כולן
    if (!elevenPlusOneRefreshing) {
        elevenPlusOneRefreshing = true;
        try {
            rows.not(product).each(function () {
                var row = jQuery(this);
                if ((parseInt(row.find('.count input').val()) || 0) > 0) {
                    calculatePrice(row);
                }
            });
        } finally {
            elevenPlusOneRefreshing = false;
        }
    }
    return freeUnits;
}

//מבצע מחיר לפי כמות (סוג 4): מי שמזמין בשורת המוצר לפחות "קנה כמות" (בבקבוקים, או בארגזים = הבקבוקים שבהם) -
//המחיר לבקבוק בשורה מתחלף למחיר המבצע. מתחת לכמות - חוזר המחיר הרגיל מהקטלוג (regular_price, single-template.php)

//המבצעים מסוג 4 של המוצר בשורה (בלי שורות בונוס/מבצע)
function quantityPricePromotions(product) {
    if (typeof promotions === 'undefined' || product.hasClass('bonus') || product.hasClass('promo')) {//לא בעמוד הזמנה
        return [];
    }
    var product_id = parseInt(product.find(".product_id span").text() || 0);
    return promotions.filter(pro => pro.type == "4" && parseInt(pro.product_get) == product_id &&
        parseFloat(pro.special_price) > 0 && pro.regular_price !== undefined && pro.regular_price !== null);
}

//הכמות בבקבוקים שממנה המבצע חל
function quantityPriceThreshold(promotion, product) {
    var buy = parseInt(promotion.buy) || 0;
    return promotion.buy_unit == "boxes" ? buy * (parseInt(product.find('.units_in_box span').text()) || 1) : buy;
}

//המבצע שחל על כמות הבקבוקים בשורה - אם כמה חלים (מדרגות), הזול ביותר. null אם אף אחד
function quantityPricePromotion(product, units) {
    var best = null;
    quantityPricePromotions(product).forEach(pro => {
        var threshold = quantityPriceThreshold(pro, product);
        if (threshold > 0 && units >= threshold && (!best || parseFloat(pro.special_price) < parseFloat(best.special_price))) {
            best = pro;
        }
    });
    return best;
}

//המחיר בשורה הוא מחיר של אחד המבצעים (שניהם עם 2 ספרות אחרי הנקודה)
function isQuantityPrice(price, productPromotions) {
    return productPromotions.some(pro => Math.abs(price - parseFloat(pro.special_price)) < 0.006);
}

//סימון שורה במחיר מבצע: צבע לשורה והערה בתחתית השורה (tr::after ב-style.css). promotion = null מוריד את הסימון
function markQuantityPrice(product, promotion) {
    product.toggleClass('quantity-price', !!promotion);
    if (promotion) {
        product.attr('data-price-note', 'מחיר מבצע ₪' + parseFloat(promotion.special_price).toFixed(2) + ' לבקבוק במקום ₪' + parseFloat(promotion.regular_price).toFixed(2));
    } else {
        product.removeAttr('data-price-note');
    }
}

//נקרא מ-calculatePrice לפני קריאת המחיר: מחליף את המחיר בשורה למחיר המבצע, או מחזיר את המחיר הרגיל. units = בקבוקים בשורה.
//מוצר בלי מבצע כזה - המחיר בשורה לא משתנה. מחיר רגיל חוזר רק אם המחיר בשורה הוא מחיר של מבצע (לא דורסים מחיר שמור אחר)
function applyQuantityPrice(product, units) {
    var productPromotions = quantityPricePromotions(product);
    if (productPromotions.length == 0) {
        markQuantityPrice(product, null);
        return;
    }
    var priceInput = product.find('.order_price input');
    var currentPrice = parseFloat(priceInput.autoNumeric('get')) || 0;
    var promotion = units > 0 ? quantityPricePromotion(product, units) : null;
    var newPrice = currentPrice;
    if (promotion) {
        newPrice = parseFloat(promotion.special_price);
    } else if (isQuantityPrice(currentPrice, productPromotions)) {
        newPrice = parseFloat(productPromotions[0].regular_price);
    }
    if (Math.abs(newPrice - currentPrice) > 0.0001) {
        priceInput.autoNumeric('set', newPrice);
    }
    markQuantityPrice(product, promotion);
}

//בטעינת הזמנה שמורה (startingDataTable ב-rivka.js) - מסמנים שורות שכבר במחיר המבצע, בלי לחשב מחדש (שלא תסומן ההזמנה כשונתה)
function markSavedQuantityPriceRows() {
    if (typeof promotions === 'undefined') {//לא בעמוד הזמנה
        return;
    }
    orderRows().each(function () {
        var row = jQuery(this);
        var units = (parseInt(row.find('.count input').val()) || 0) > 0 ? countUnitsForProduct(row) : 0;
        var promotion = units > 0 ? quantityPricePromotion(row, units) : null;
        var currentPrice = parseFloat(row.find('.order_price input').autoNumeric('get')) || 0;
        markQuantityPrice(row, promotion && isQuantityPrice(currentPrice, [promotion]) ? promotion : null);
    });
}

function checkPromotions(product, currentValue){
    var sourceKey = product.find(".sort-column").text();
    var supplier_id = parseInt(product.find(".supplier_id span").text() || 0);
    var product_id = parseInt(product.find(".product_id span").text() || 0);

    var relevant_promotions = (promotionsByProduct[product_id] ?? []).slice();
    if (promotionsBySupplier[supplier_id]) {
        var promotion_Supplier = promotionsBySupplier[supplier_id].slice()
        promotion_Supplier.forEach(pro_s => {
            relevant_promotions.push(pro_s );
        });

    }
    var currentCount = countUnitsForProduct(product, currentValue);

    relevant_promotions.forEach(pro => {
        var needToBuy = parseInt(pro.buy);
        var countToGet = parseInt(pro.get);
        var product_get = (pro.type == "3" ? product_id : pro.product_get);
        var productPromo = orderRows().filter(".promo").has("td.product_id input[type=hidden][value=" + product_get + "]").first();
        switch (pro.type) {
            case "1": //  קנה קבל
              /*  if(currentValue ==0){
                    jQuery("tr.promo:has(.product_id input[type=hidden][value=" + pro.product_get + "])").eq(0)
                        .find(".count input").val(0);
                    jQuery("tr.promo:has(.product_id input[type=hidden][value=" + pro.product_get + "])").eq(0).hide();
                    return;
                }*/

                var countProductsInOrder = 0;
                var productsInSpecial = null;
                if (pro.products_buy ) {
                     productsInSpecial = JSON.parse(pro.products_buy);
                }
                if(Array.isArray(productsInSpecial)) {
                        productsInSpecial.forEach(productId => {
                            orderRows().filter(".in-cart:not(.bonus,.promo)").has(".product_id input[type=hidden][value=" + productId + "]").each(function (k, p) {
                                countProductsInOrder += countUnitsForProduct(p);
                                //countProductsInOrder += parseInt(jQuery(p).find(".count input").val());
                            });
                        });
                }
                else {
                    orderRows().filter(".in-cart:not(.bonus,.promo)").each(function () {
                        const row = jQuery(this);

                        if (row.find("td.supplier_id span").text().trim() !== pro.supplier_id) {
                            return;
                        }
                        countProductsInOrder += countUnitsForProduct(row);//parseInt(p.find(".count input").val());
                    });
                }
                var countPromotions = getCountPromotions(pro.product_get);
                var productToGet = orderRows().filter(":not(.bonus,.promo)").has("td.product_id input[type=hidden][value=" + pro.product_get + "]").first();

                    var toAdd = countToGet * parseInt(countProductsInOrder / needToBuy);

                    if (countPromotions == 0 && productPromo.length==0) {// קורה כי הכמות לארגז לא מדויקת לכמות המבצע
                        if(toAdd >0) addProdoctBonus(productToGet, toAdd,sourceKey);
                    } else {
                        productPromo.find(".count input").val(toAdd);
                        if(toAdd ==0){  productPromo.hide();}
                        else {productPromo.show();}
                    }

                break;
            case "2": //  קנה מעל
                var priceToSupplier = 0;

                orderRows().filter(".in-cart:not(.bonus,.promo)").each(function () {
                    const row = jQuery(this);

                    if (row.find("td.supplier_id span").text().trim() !== pro.supplier_id) {
                        return;
                    }
                    priceToSupplier += parseFloat(row.find("td.total input").autoNumeric('get')) || 0;
                });
                var countPromotions = getCountPromotions(pro.product_get);
                if (priceToSupplier >= parseFloat( pro.price_more)) {

                    if (pro.get && countPromotions == 0 ) {
                        if( productPromo.length>0){
                            productPromo.find(".count input").val(countToGet);
                            productPromo.show();
                        }
                        else {
                            var productToGet = orderRows().filter(":not(.bonus,.promo)").has("td.product_id input[type=hidden][value=" + pro.product_get + "]").first();
                            //var productToGet = jQuery("tr:not(.bonus,.promo):has(.product_id input[type=hidden][value=" + pro.product_get + "])");
                            addProdoctBonus(productToGet, countToGet, sourceKey);
                        }
                        break;
                    }

                    if (pro.discount) {//
                        jQuery("input[name=discount]").autoNumeric('set', pro.discount);
                        calculateForPayment(jQuery("input[name=total]").val());
                    /*    var totalOrder = jQuery("input[name=total]").val();
                        jQuery("input[name=total]").autoNumeric('set', totalOrder * (100 - parseFloat(pro.discount)) / 100)
*/
                    }
                }
                else{
                    if (pro.get && countPromotions > 0) {
                        productPromo.find(".count input").val(0);
                        productPromo.hide();

                        //removeProdoctFromOrder(productToGet)
                        break;
                    }

                    if (pro.discount) {
                        jQuery("input[name=discount]").autoNumeric('set', '');
                        calculateForPayment(jQuery("input[name=total]").val());
                    }
                }
                break;
            case "3": //  11+1 - ההנחה נכתבת בשורת המוצר ב-calculatePrice (applyElevenPlusOne), בלי שורת מבצע נוספת
                break;
        }
    });
}
