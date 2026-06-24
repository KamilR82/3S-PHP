<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

trait Patterns
{
	const pattern_pin_code = '^\d{4}$'; //4 numbers
	const pattern_pin_code_wide = '^\d{4,}$'; //4 or more numbers
	const pattern_password_weak = '^.{4,}$'; //must contain at least four any chars
	const pattern_password = '^(?=.*[0-9])(?=.*[a-z])(?=.*[A-Z]).{6,}$'; //6 chars: at least one UPPER, lower, number
	const pattern_password_strong = '^(?=.*[0-9])(?=.*[a-z])(?=.*[A-Z])(?=.*[!@#$%^&*_=+]).{8,}$'; //8 chars: at least one UPPER, lower, number, special char

	const pattern_email = '^[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}$'; //who@where.domain
	const pattern_phone = '^[+]?[0-9 ]*$'; //phone number
	const pattern_iban = '^([A-Z]{2}[ \-]?[0-9]{2})(?=(?:[ \-]?[A-Z0-9]){9,30}$)((?:[ \-]?[A-Z0-9]{3,5}){2,7})([ \-]?[A-Z0-9]{1,3})?$';
	const pattern_url = '^https?:\/\/(?:(?:[a-zA-Z\u00a1-\uffff0-9]+-?)*[a-zA-Z\u00a1-\uffff0-9]+)(?:\.(?:[a-zA-Z\u00a1-\uffff0-9]+-?)*[a-zA-Z\u00a1-\uffff0-9]+)*(?:\.(?:[a-zA-Z\u00a1-\uffff]{2,}))(?::\d{2,5})?(?:\/[^\s]*)?$';
	const pattern_dec = '^\d*$'; //DEC string
	const pattern_hex = '^[a-fA-F\d]+$'; //HEX string
	const pattern_code39 = '^[A-Z0-9-. $/+%]+$'; //Barcode 3of9

	const pattern_price = '^(0*[1-9][0-9]*(\.[0-9]+)?|0+\.[0-9]*[1-9][0-9]*)$'; //only positive
	const pattern_num = '^\d+(\.\d{1,2})?$'; //positive or zero
	const pattern_float = '^[-+]?\d+(\.\d{1,2})?$'; //positive or zero or negative

	const pattern_year = '^[1-2][0-9]{3}$'; //YYYY
	const pattern_date_us = '^((19\d{2})|(2\d{3}))-(0[1-9]|1[012])-(0[1-9]|1[0-9]|2[0-9]|3[01])$'; //USA dates half validation YYYY-MM-DD
	const pattern_date_eu = '^(?:(?:31(\.)(?:0?[13578]|1[02]))\1|(?:(?:29|30)(\.)(?:0?[1,3-9]|1[0-2])\2))(?:(?:1[6-9]|[2-9]\d)\d{2})$|^(?:29(\.)0?2\3(?:(?:(?:1[6-9]|[2-9]\d)(?:0[48]|[2468][048]|[13579][26])|(?:(?:16|[2468][048]|[3579][26])00))))$|^(?:0?[1-9]|1\d|2[0-8])(\.)(?:(?:0?[1-9])|(?:1[0-2]))\4(?:(?:1[6-9]|[2-9]\d)\d{2})$'; //Europe dates full validation d.m.yyyy (min 1.1.1600 - max 31.12.9999)
	const pattern_time = '^([01]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$'; //HH:MM:SS
	const pattern_timestamp = '^((19\d{2})|(2\d{3}))-(0[1-9]|1[012])-(0[1-9]|1[0-9]|2[0-9]|3[01]) ([01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$'; //pattern_date_us.' '.pattern_time
}
