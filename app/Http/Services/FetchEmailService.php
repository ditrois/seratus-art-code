<?php

namespace App\Http\Services;

use App\Models\GlobalData;
use App\Models\Sale;
use App\Models\Transaction;
use App\Services\InboundMailbox;
use Carbon\Carbon;
use DateTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FetchEmailService
{
    public function fetchTokped()
    {
        return $this->serialized(fn () => $this->importTokped());
    }

    public function fetchEtsy()
    {
        return $this->serialized(fn () => $this->importEtsy());
    }

    public function fetchShopee()
    {
        return $this->serialized(fn () => $this->importShopee());
    }

    private function serialized(\Closure $import)
    {
        // One writer across the manual endpoint and all three scheduled imports.
        // A non-expiring file lock is released automatically on process exit/crash.
        $lock = fopen(storage_path('framework/seratus-email-import.lock'), 'c');
        if ($lock === false) {
            throw new \RuntimeException('Cannot open Seratus import lock.');
        }
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            Log::info('Seratus email import skipped: another import owns the lock.');

            return false;
        }
        try {
            return $import();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function importTokped()
    {
        $mailbox = app(InboundMailbox::class);

        // new order tokopedia
        $last_tokped_email_fetch = GlobalData::where('key', 'last_tokped_email_fetch')->first();

        $date = date('d-M-Y', strtotime($last_tokped_email_fetch->value));


        $searchCriteria = 'SINCE "'.$date.'" SUBJECT "Ada Pesanan baru dari"';
        $mails = $mailbox->searchMailbox($searchCriteria);


        $invoicePattern = '/INV\/\d+\/MPL\/\w+/';
        $datePattern = '/(\d{1,2} \w+ \d{4})/';
        $productPattern = '/<p class=".*?p-prod-name">\s*(.*?)\s*<\/p>.*?<p class=".*?p-prod-qty-price">\s*(\d+)\s*x\s*Rp([\d\.]+)\s*<\/p>/s'; // Pattern to match name, quantity, and price for each product

        $monthNames = [
            'Januari' => 'January',
            'Februari' => 'February',
            'Maret' => 'March',
            'April' => 'April',
            'Mei' => 'May',
            'Juni' => 'June',
            'Juli' => 'July',
            'Agustus' => 'August',
            'September' => 'September',
            'Oktober' => 'October',
            'November' => 'November',
            'Desember' => 'December',
        ];

        foreach ($mails as $mailId) {
            $mail = $mailbox->getMail($mailId);

            preg_match($invoicePattern, $mail->textHtml, $invoice);
            preg_match($datePattern, $mail->textHtml, $date);
            preg_match_all($productPattern, $mail->textHtml, $products, PREG_SET_ORDER);
            if (empty($invoice[0]) || empty($date[1]) || ! $products) {
                throw new \RuntimeException('Tokopedia message format is incomplete; import cursor was not advanced.');
            }
            DB::transaction(function () use ($invoice, $date, $products, $monthNames) {


                $findTransaction = Transaction::where('unique_code', $invoice[0])->get();

                if ($findTransaction->count() > 0) {
                } else {
                    $dateString = $date[1];
                    foreach ($monthNames as $indonesianMonth => $englishMonth) {
                        $dateString = str_replace($indonesianMonth, $englishMonth, $dateString);
                    }
                    $dateObj = DateTime::createFromFormat('d M Y', $dateString);
                    if ($dateObj !== false) {
                        $dateLast = $dateObj->format('Y-m-d H:i:s');
                    } else {
                        $dateLast = now();
                    }

                    $transaction = Transaction::create([
                        'unique_code' => $invoice[0],
                        'status' => 'pending',
                        'source' => 'tokped',
                        'date' => $dateLast,
                        'description' => '',
                    ]);

                    foreach ($products as $product) {
                        $name = trim($product[1]);
                        $quantity = $product[2];
                        $price = intval(str_replace('.', '', $product[3]));


                        Sale::create([
                            'transaction_id' => $transaction->id,
                            'amount' => $quantity * $price,
                            'description' => $quantity.'X '.$name,
                            'date' => $dateLast,
                        ]);

                        $transaction->update([
                            'description' => $transaction->description.' '.$quantity.'X '.$name,
                        ]);
                    }
                }
            });
        }
        $last_tokped_email_fetch->update(['value' => date('d-M-Y')]);
        $mailbox = null;
    }

    private function importEtsy()
    {
        $mailbox = app(InboundMailbox::class);

        // new order tokopedia
        $last_etsy_email_fetch = GlobalData::where('key', 'last_etsy_email_fetch')->first();


        $date = date('d-M-Y', strtotime($last_etsy_email_fetch->value));


        $searchCriteria = 'SINCE "'.$date.'" TEXT "Congratulations on your Etsy sale"';
        $mails = $mailbox->searchMailbox($searchCriteria);


        $monthNames = [
            'Jan' => 'January',
            'Feb' => 'February',
            'Mar' => 'March',
            'Apr' => 'April',
            'May' => 'May',
            'Jun' => 'June',
            'Jul' => 'July',
            'Aug' => 'August',
            'Sep' => 'September',
            'Oct' => 'October',
            'Nov' => 'November',
            'Dec' => 'December',
        ];

        foreach ($mails as $mailId) {
            $mail = $mailbox->getMail($mailId);

            preg_match('/order number is:\s*<a[^>]*>(\d+)<\/a>/i', $mail->textHtml, $orderNumber);
            preg_match('/Paid via Etsy Payments on (\d{2} [A-Za-z]{3}, \d{4})/', $mail->textHtml, $date);
            preg_match_all('/<div[^>]*>\s*<a[^>]*>\s*([^<]+)\s*<\/a>\s*<\/div>/', $mail->textHtml, $name);
            preg_match_all('/<div[^>]*>\s*Quantity:\s*([0-9]+)\s*<\/div>/', $mail->textHtml, $quantity);
            preg_match_all('/<div[^>]*>\s*Price:\s*([^<]+)\s*<\/div>/', $mail->textHtml, $price);
            if (empty($orderNumber[1]) || empty($quantity[1]) || count($price[1]) !== count($quantity[1]) || count($name[1]) < count($quantity[1])) {
                throw new \RuntimeException('Etsy message format is incomplete; import cursor was not advanced.');
            }
            DB::transaction(function () use ($mail, $orderNumber, $date, $name, $quantity, $price, $monthNames) {

                $findTransaction = Transaction::where('unique_code', $orderNumber[1])->get();

                if ($findTransaction->count() > 0) {
                } else {


                    $datePatternCheck = '/^\d{2} (Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec), \d{4}$/';
                    $dateString = isset($date[1]) ? $date[1] : $mail->date;
                    if (preg_match($datePatternCheck, $dateString)) {
                        foreach ($monthNames as $indonesianMonth => $englishMonth) {
                            $dateString = str_replace(($indonesianMonth.','), $englishMonth, $dateString);
                        }
                        $dateObj = DateTime::createFromFormat('d M Y', $dateString);
                        if ($dateObj !== false) {
                            $dateLast = $dateObj->format('Y-m-d H:i:s');
                        } else {
                            $dateLast = now();
                        }
                    } else {
                        $dateLast = Carbon::createFromFormat('Y-m-d H:i:s', $dateString)->format('Y-m-d');
                    }

                    $transaction = Transaction::create([
                        'unique_code' => $orderNumber[1],
                        'status' => 'pending',
                        'source' => 'etsy',
                        'date' => $dateLast,
                        'description' => '',
                    ]);

                    for ($i = 0; $i < count($quantity[1]); $i++) {

                        if ($name[1][0] == 'Learn more') {
                            $nameFinal = $name[1][$i + 1];
                        } else {
                            $nameFinal = $name[1][$i];
                        }

                        $name0 = trim(str_replace(['"', '  '], '', str_replace('\\r\\n', '', json_encode($nameFinal))));
                        $quantity0 = json_encode($quantity[1][$i]);
                        $price0 = str_replace('Rp ', '', str_replace(',', '', json_encode($price[1][$i])));

                        $quantity2 = filter_var($quantity0, FILTER_SANITIZE_NUMBER_INT);
                        $price2 = filter_var($price0, FILTER_SANITIZE_NUMBER_INT);


                        Sale::create([
                            'transaction_id' => $transaction->id,
                            'amount' => $quantity2 * $price2,
                            'description' => $quantity2.'X '.$name0,
                            'date' => $dateLast,
                        ]);

                        $transaction->update([
                            'description' => $transaction->description.' '.$quantity2.'X '.$name0,
                        ]);
                    }

                }
            });
        }
        $last_etsy_email_fetch->update(['value' => date('d-M-Y')]);
        $mailbox = null;
    }

    private function importShopee()
    {
        $mailbox = app(InboundMailbox::class);

        // new order shopee
        $last_shopee_email_fetch = GlobalData::where('key', 'last_shopee_email_fetch')->first();

        $date = date('d-M-Y', strtotime($last_shopee_email_fetch->value));


        $searchCriteria2 = 'SINCE "'.$date.'" SUBJECT "Pesanan" SUBJECT "Siap Dikirim"';
        $searchCriteria = 'SINCE "'.$date.'" SUBJECT "Pesanan" SUBJECT "Telah Dikonfirmasi"';

        $mails = $mailbox->searchMailbox($searchCriteria);
        $mails2 = $mailbox->searchMailbox($searchCriteria2);

        // The two searches can overlap; fetch/parse each UID only once.
        $allMails = array_values(array_unique(array_merge($mails, $mails2)));


        $invoicePattern = '/#(\w{14})/';
        $datePattern = '/(\d{1,2}\/\d{1,2}\/\d{4}|\d{1,2} \w{3} \d{4})/';

        $monthNames = [
            'Jan' => 'January',
            'Feb' => 'February',
            'Mar' => 'March',
            'Apr' => 'April',
            'Mei' => 'May',
            'Jun' => 'June',
            'Jul' => 'July',
            'Ags' => 'August',
            'Sep' => 'September',
            'Okt' => 'October',
            'Nov' => 'November',
            'Des' => 'December',
        ];

        foreach ($allMails as $mailId) {
            $mail = $mailbox->getMail($mailId);

            preg_match($invoicePattern, $mail->textHtml, $invoice);
            preg_match($datePattern, $mail->textHtml, $date);
            preg_match_all('/<td[^>]*>\s*\d+\.\s*([^<]+)\s*<\/td>/i', $mail->textHtml, $productsName);
            preg_match_all('/<td[^>]*>\s*Jumlah:\s*<\/td>\s*<td[^>]*>\s*(\d+)\s*<\/td>/i', $mail->textHtml, $productsJumlah);
            preg_match_all('/<td[^>]*>\s*Harga:\s*<\/td>\s*<td[^>]*>\s*([^<]+)\s*<\/td>/i', $mail->textHtml, $productsHarga);
            if (empty($invoice[0]) || empty($date[1]) || empty($productsName[1]) || count($productsJumlah[1]) !== count($productsName[1]) || count($productsHarga[1]) !== count($productsName[1])) {
                throw new \RuntimeException('Shopee message format is incomplete; import cursor was not advanced.');
            }
            DB::transaction(function () use ($invoice, $date, $productsName, $productsJumlah, $productsHarga, $monthNames) {

                $invoiceNumber = $invoice[0];

                $findTransaction = Transaction::where('unique_code', $invoiceNumber)->get();

                if ($findTransaction->count() > 0) {
                } else {



                    $datePatternCheck = '/^\d{1,2} (Jan|Feb|Mar|Apr|Mei|Jun|Jul|Ags|Sep|Okt|Nov|Des) \d{4}$/';


                    $dateString = $date[1];
                    if (preg_match($datePatternCheck, $date[1])) {
                        foreach ($monthNames as $indonesianMonth => $englishMonth) {
                            $dateString = str_replace($indonesianMonth, $englishMonth, $dateString);
                        }
                        $dateObj = DateTime::createFromFormat('d M Y', $dateString);
                        if ($dateObj !== false) {
                            $dateLast = $dateObj->format('Y-m-d H:i:s');
                        } else {
                            $dateLast = now();
                        }
                    } else {
                        $dateLast = Carbon::createFromFormat('d/m/Y', $date[1])->format('Y-m-d');
                    }

                    $transaction = Transaction::create([
                        'unique_code' => $invoice[0],
                        'status' => 'pending',
                        'source' => 'shopee',
                        'date' => $dateLast,
                        'description' => '',
                    ]);

                    for ($i = 0; $i < count($productsName[1]); $i++) {
                        $name = trim(str_replace(['"', '  '], '', str_replace('\\r\\n', '', json_encode($productsName[1][$i]))));
                        $quantity = json_encode($productsJumlah[1][$i]);
                        $price = str_replace('Rp ', '', str_replace(',', '', json_encode($productsHarga[1][$i])));

                        $quantity2 = filter_var($quantity, FILTER_SANITIZE_NUMBER_INT);
                        $price2 = filter_var($price, FILTER_SANITIZE_NUMBER_INT);


                        Sale::create([
                            'transaction_id' => $transaction->id,
                            'amount' => $quantity2 * $price2,
                            'description' => $quantity2.'X '.$name,
                            'date' => $dateLast,
                        ]);

                        $transaction->update([
                            'description' => $transaction->description.' '.$quantity2.'X '.$name,
                        ]);
                    }
                }
            });
        }
        $last_shopee_email_fetch->update(['value' => date('d-M-Y')]);
        $mailbox = null;
    }
}
