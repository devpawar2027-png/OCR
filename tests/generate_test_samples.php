<?php
/**
 * Test Sample Generator
 * Creates realistic test cases for English invoices, Gujarati records,
 * receipts, certificates, unfamiliar documents, and edge cases.
 */

declare(strict_types=1);

$samplesDir = __DIR__ . '/samples';
if (!is_dir($samplesDir)) {
    mkdir($samplesDir, 0777, true);
}

$fontBold = dirname(__DIR__) . '/assets/fonts/NotoSansGujarati-Bold.ttf';
$fontRegular = dirname(__DIR__) . '/assets/fonts/NotoSansGujarati-Regular.ttf';

if (!file_exists($fontBold)) {
    $fontBold = dirname(__DIR__) . '/assets/fonts/NirmalaB.ttf';
    $fontRegular = dirname(__DIR__) . '/assets/fonts/Nirmala.ttf';
}

echo "Generating test sample assets...\n";

// 1. Gujarati Invoice Image
if (extension_loaded('gd') && file_exists($fontBold)) {
    $w = 900;
    $h = 800;
    $im = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($im, 255, 255, 255);
    $textDark = imagecolorallocate($im, 15, 23, 42);
    $border = imagecolorallocate($im, 203, 213, 225);
    $primary = imagecolorallocate($im, 27, 82, 139);

    imagefilledrectangle($im, 0, 0, $w, $h, $bg);
    imagerectangle($im, 15, 15, $w - 15, $h - 15, $border);

    // Title
    imagettftext($im, 18, 0, 30, 60, $primary, $fontBold, 'શ્રી ગણેશ ટ્રેડિંગ કંપની - ટેક્સ ઇનવોઇસ');
    imagettftext($im, 10, 0, 30, 85, $textDark, $fontRegular, 'જીએસટી નંબર: 24AABCS1429B1Z8 | અમદાવાદ, ગુજરાત');

    imageline($im, 30, 105, $w - 30, 105, $border);

    // Key-Value Fields
    imagettftext($im, 12, 0, 35, 140, $textDark, $fontBold, 'ઇનવોઇસ નંબર:');
    imagettftext($im, 12, 0, 180, 140, $textDark, $fontRegular, 'GUJ-2026-9041');

    imagettftext($im, 12, 0, 500, 140, $textDark, $fontBold, 'તારીખ:');
    imagettftext($im, 12, 0, 580, 140, $textDark, $fontRegular, '૧૮/૧૦/૨૦૨૬');

    imagettftext($im, 12, 0, 35, 180, $textDark, $fontBold, 'ગ્રાહકનું નામ:');
    imagettftext($im, 12, 0, 180, 180, $textDark, $fontRegular, 'પટેલ રમેશભાઈ કેશવલાલ');

    imagettftext($im, 12, 0, 500, 180, $textDark, $fontBold, 'મોબાઈલ:');
    imagettftext($im, 12, 0, 580, 180, $textDark, $fontRegular, '૯૮૨૫૦૧૨૩૪૫');

    imagettftext($im, 12, 0, 35, 220, $textDark, $fontBold, 'સરનામું:');
    imagettftext($im, 12, 0, 180, 220, $textDark, $fontRegular, 'મુ. અમૃતપુરા, તા. કડી, જી. મહેસાણા');

    // Table Header
    imagefilledrectangle($im, 30, 260, $w - 30, 295, imagecolorallocate($im, 241, 245, 249));
    imagettftext($im, 11, 0, 45, 283, $textDark, $fontBold, 'ક્રમ');
    imagettftext($im, 11, 0, 120, 283, $textDark, $fontBold, 'માલની વિગત (Item Description)');
    imagettftext($im, 11, 0, 520, 283, $textDark, $fontBold, 'જથ્થો (Qty)');
    imagettftext($im, 11, 0, 640, 283, $textDark, $fontBold, 'ભાવ (Rate)');
    imagettftext($im, 11, 0, 760, 283, $textDark, $fontBold, 'કુલ રકમ');

    // Rows
    $tableData = [
        ['૧', 'કપાસિય બીજ (૫૦ કિલો)', '૨ થેલી', '૨૫૦૦.૦૦', '૫૦૦૦.૦૦'],
        ['૨', 'ડ્રિપ ઇરિગેશન પાઇપ ૧૬ એમએમ', '૪ બંડલ', '૧૨૦૦.૦૦', '૪૮૦૦.૦૦'],
        ['૩', 'ઓર્ગેનિક ખાતર બેગ', '૧૦ થેલી', '૫૫૦.૦૦', '૫૫૦૦.૦૦'],
    ];

    $y = 330;
    foreach ($tableData as $row) {
        imagettftext($im, 10, 0, 50, $y, $textDark, $fontRegular, $row[0]);
        imagettftext($im, 10, 0, 120, $y, $textDark, $fontRegular, $row[1]);
        imagettftext($im, 10, 0, 530, $y, $textDark, $fontRegular, $row[2]);
        imagettftext($im, 10, 0, 650, $y, $textDark, $fontRegular, $row[3]);
        imagettftext($im, 10, 0, 760, $y, $textDark, $fontRegular, $row[4]);
        imageline($im, 30, $y + 15, $w - 30, $y + 15, imagecolorallocate($im, 241, 245, 249));
        $y += 45;
    }

    // Totals
    imagettftext($im, 12, 0, 550, 520, $textDark, $fontBold, 'કુલ રકમ:');
    imagettftext($im, 12, 0, 740, 520, $textDark, $fontBold, '₹ ૧૫,૩૦૦.૦૦');

    imagettftext($im, 10, 0, 35, 620, $textDark, $fontBold, 'ચુકવણી શરતો:');
    imagettftext($im, 10, 0, 35, 645, $textDark, $fontRegular, '૧. માલ વેચ્યા પછી પાછો લેવામાં આવશે નહીં.');
    imagettftext($im, 10, 0, 35, 670, $textDark, $fontRegular, '૨. તમામ વિવાદ અમદાવાદ ન્યાયક્ષેત્ર હેઠળ રહેશે.');

    imagepng($im, $samplesDir . '/sample_gujarati_invoice.png');
    imagedestroy($im);
    echo " -> sample_gujarati_invoice.png created.\n";
}

// 2. Mixed Gujarati-English Receipt Image
if (extension_loaded('gd') && file_exists($fontBold)) {
    $w = 800;
    $h = 550;
    $im = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($im, 255, 255, 255);
    $textDark = imagecolorallocate($im, 15, 23, 42);
    $border = imagecolorallocate($im, 226, 232, 240);
    $accent = imagecolorallocate($im, 13, 148, 136);

    imagefilledrectangle($im, 0, 0, $w, $h, $bg);
    imagerectangle($im, 12, 12, $w - 12, $h - 12, $border);

    imagettftext($im, 16, 0, 30, 50, $accent, $fontBold, 'OFFICIAL RECEIPT / અધિકૃત પહોંચ');
    imagettftext($im, 9, 0, 30, 75, $textDark, $fontRegular, 'Gujarat Agro Development Society • Govt Reg No: GUJ/7812/2020');

    imageline($im, 30, 90, $w - 30, 90, $border);

    imagettftext($im, 11, 0, 40, 130, $textDark, $fontBold, 'Receipt No:');
    imagettftext($im, 11, 0, 180, 130, $textDark, $fontRegular, 'RCP-2026-4482');

    imagettftext($im, 11, 0, 450, 130, $textDark, $fontBold, 'ચુકવણી તારીખ (Date):');
    imagettftext($im, 11, 0, 630, 130, $textDark, $fontRegular, '21/10/2026');

    imagettftext($im, 11, 0, 40, 180, $textDark, $fontBold, 'Received From (નામ):');
    imagettftext($im, 11, 0, 240, 180, $textDark, $fontRegular, 'વિજયભાઈ પ્રવીણચંદ્ર પટેલ');

    imagettftext($im, 11, 0, 40, 230, $textDark, $fontBold, 'Amount Paid (રકમ):');
    imagettftext($im, 13, 0, 240, 230, $accent, $fontBold, '₹ 18,500.00');

    imagettftext($im, 11, 0, 40, 280, $textDark, $fontBold, 'Payment Purpose (હેતુ):');
    imagettftext($im, 11, 0, 240, 280, $textDark, $fontRegular, 'સોલાર પંપ સબસિડી પ્રોસેસિંગ ફી');

    imagettftext($im, 11, 0, 40, 330, $textDark, $fontBold, 'Payment Mode:');
    imagettftext($im, 11, 0, 240, 330, $textDark, $fontRegular, 'UPI Transfer (Ref: 42918820491)');

    imagettftext($im, 10, 0, 480, 450, $textDark, $fontBold, 'Authorized Signatory');
    imagettftext($im, 9, 0, 480, 470, $textDark, $fontRegular, 'અધિકૃત સહી / સ્ટેમ્પ');

    imagepng($im, $samplesDir . '/sample_mixed_receipt.png');
    imagedestroy($im);
    echo " -> sample_mixed_receipt.png created.\n";
}

// 3. Certificate Image
if (extension_loaded('gd') && file_exists($fontBold)) {
    $w = 850;
    $h = 600;
    $im = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($im, 254, 252, 232); // ivory
    $dark = imagecolorallocate($im, 30, 41, 59);
    $gold = imagecolorallocate($im, 180, 83, 9);
    $border = imagecolorallocate($im, 217, 119, 6);

    imagefilledrectangle($im, 0, 0, $w, $h, $bg);
    imagerectangle($im, 20, 20, $w - 20, $h - 20, $border);
    imagerectangle($im, 24, 24, $w - 24, $h - 24, $border);

    imagettftext($im, 22, 0, 210, 80, $gold, $fontBold, 'CERTIFICATE OF COMPLETION');
    imagettftext($im, 10, 0, 260, 115, $dark, $fontRegular, 'THIS IS PROUDLY PRESENTED TO');

    imagettftext($im, 20, 0, 270, 180, $dark, $fontBold, 'Rahul R. Mehta');
    imageline($im, 180, 195, $w - 180, 195, $border);

    imagettftext($im, 11, 0, 140, 240, $dark, $fontRegular, 'for successfully passing the certification examination in:');
    imagettftext($im, 14, 0, 200, 280, $dark, $fontBold, 'Advanced Document Text Extraction & OCR Engineering');

    imagettftext($im, 11, 0, 100, 360, $dark, $fontBold, 'Certificate ID:');
    imagettftext($im, 11, 0, 240, 360, $dark, $fontRegular, 'CERT-2026-99214');

    imagettftext($im, 11, 0, 500, 360, $dark, $fontBold, 'Date of Issue:');
    imagettftext($im, 11, 0, 620, 360, $dark, $fontRegular, '15/10/2026');

    imagettftext($im, 11, 0, 100, 410, $dark, $fontBold, 'Grade / Status:');
    imagettftext($im, 11, 0, 240, 410, $gold, $fontBold, 'Distinction (Grade A+)');

    imagettftext($im, 10, 0, 100, 510, $dark, $fontBold, 'Dr. Robert E. Vance');
    imagettftext($im, 9, 0, 100, 530, $dark, $fontRegular, 'Program Director');

    imagettftext($im, 10, 0, 550, 510, $dark, $fontBold, 'Kavita Dave');
    imagettftext($im, 9, 0, 550, 530, $dark, $fontRegular, 'Exam Controller');

    imagepng($im, $samplesDir . '/sample_certificate.png');
    imagedestroy($im);
    echo " -> sample_certificate.png created.\n";
}

// 4. Blurry Image (to trigger confidence warning & verification flag)
if (file_exists($samplesDir . '/sample_mixed_receipt.png')) {
    $src = imagecreatefrompng($samplesDir . '/sample_mixed_receipt.png');
    // Apply heavy blur
    for ($i = 0; $i < 6; $i++) {
        imagefilter($src, IMG_FILTER_GAUSSIAN_BLUR);
    }
    // Add noise
    imagepng($src, $samplesDir . '/sample_blurry_image.png');
    imagedestroy($src);
    echo " -> sample_blurry_image.png created.\n";
}

// 5. Unfamiliar Document (Medical Equipment Calibration Sheet)
if (extension_loaded('gd') && file_exists($fontBold)) {
    $w = 800;
    $h = 550;
    $im = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($im, 255, 255, 255);
    $dark = imagecolorallocate($im, 15, 23, 42);
    $border = imagecolorallocate($im, 203, 213, 225);

    imagefilledrectangle($im, 0, 0, $w, $h, $bg);
    imagerectangle($im, 10, 10, $w - 10, $h - 10, $border);

    imagettftext($im, 15, 0, 30, 45, $dark, $fontBold, 'EQUIPMENT CALIBRATION LOG (Unfamiliar Schema)');
    imagettftext($im, 10, 0, 30, 70, $dark, $fontRegular, 'Laboratory Precision Protocol #QMS-802');

    imageline($im, 30, 85, $w - 30, 85, $border);

    imagettftext($im, 11, 0, 35, 120, $dark, $fontBold, 'Apparatus Serial Number:');
    imagettftext($im, 11, 0, 260, 120, $dark, $fontRegular, 'SN-OPT-7749-X');

    imagettftext($im, 11, 0, 35, 160, $dark, $fontBold, 'Laser Optical Bandwidth:');
    imagettftext($im, 11, 0, 260, 160, $dark, $fontRegular, '850 nm +/- 5%');

    imagettftext($im, 11, 0, 35, 200, $dark, $fontBold, 'Chamber Vacuum Pressure:');
    imagettftext($im, 11, 0, 260, 200, $dark, $fontRegular, '0.0034 Torr');

    imagettftext($im, 11, 0, 35, 240, $dark, $fontBold, 'Inspection Pass Status:');
    imagettftext($im, 11, 0, 260, 240, $dark, $fontRegular, 'CERTIFIED OPERATIONAL');

    imagettftext($im, 11, 0, 35, 280, $dark, $fontBold, 'Next Calibration Due:');
    imagettftext($im, 11, 0, 260, 280, $dark, $fontRegular, '2027-10-21');

    imagepng($im, $samplesDir . '/sample_unfamiliar_document.png');
    imagedestroy($im);
    echo " -> sample_unfamiliar_document.png created.\n";
}

// 6. Corrupted PDF sample (invalid header and truncated content)
file_put_contents($samplesDir . '/sample_corrupted.pdf', "%PDF-1.4\n%corrupted broken file byte stream EOF error 0000000000");
echo " -> sample_corrupted.pdf created.\n";

// 7. Forbidden executable sample (for upload security rejection test)
file_put_contents($samplesDir . '/sample_forbidden.exe', "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00fake_executable");
echo " -> sample_forbidden.exe created.\n";

echo "All test samples created successfully!\n";
