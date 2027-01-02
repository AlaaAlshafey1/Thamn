<?php
namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\OrderDetails;
use App\Models\OrderFiles;
use App\Models\QuestionOption;
use App\Models\QuestionStep;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Services\OpenAIService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use App\Http\Traits\FCMOperation;

class OrderController extends Controller
{
    use FCMOperation;

    public function store(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'status' => 'nullable|string',
            'answers' => 'required|array',
            'answers.*.question_id' => 'nullable|integer',
            'answers.*.option_id' => 'nullable',
            'answers.*.sub_option_id' => 'nullable',
            'answers.*.value' => 'nullable|string',
            'answers.*.price' => 'nullable|numeric',
            'answers.*.status' => 'nullable|integer',
            'answers.*.stageing' => 'nullable|integer',
            'can_send_to_market' => 'nullable|boolean',
            'sale_terms_accepted' => 'nullable|boolean',
            'create_image_ai' => 'nullable|boolean',
        ]);


        $createImageAi = $request->boolean('create_image_ai') || $request->input('create_image_ai') == 1;
        $saleTermsAccepted = $request->has('sale_terms_accepted')
            ? $request->boolean('sale_terms_accepted')
            : true;

        $initialStatus = $request->status ?? 'notPaid';
        if (in_array($initialStatus, ['beingEstimated', 'beingReEstimated', 'estimated', 'reEstimated', '0', 0])) {
            $initialStatus = 'notPaid';
        }

        $order = Order::create([
            'user_id' => $user->id,
            'category_id' => $request->category_id ?? 1,
            'status' => $initialStatus,
            'payload' => json_encode($request->answers),
            'can_send_to_market' => $request->can_send_to_market ? true : false,
            'sale_terms_accepted' => $saleTermsAccepted,
            'create_image_ai' => $createImageAi,
        ]);

        $totalPrice = 0;
        $details = [];

        // Validate question_ids and option_ids upfront to prevent foreign key constraint violations or crashes from stale/deleted cached questions
        $allQuestionIds = [];
        $allOptionIds = [];
        foreach ($request->answers as $answer) {
            if (!empty($answer['question_id'])) {
                $allQuestionIds[] = (int) $answer['question_id'];
            }
            $opt = $answer['option_id'] ?? null;
            if (is_array($opt)) {
                $allOptionIds = array_merge($allOptionIds, $opt);
            } elseif ($opt !== null) {
                $allOptionIds[] = $opt;
            }
            $subOpt = $answer['sub_option_id'] ?? null;
            if ($subOpt !== null) {
                $allOptionIds[] = $subOpt;
            }
        }
        $validQuestionIds = \App\Models\Question::whereIn('id', array_unique($allQuestionIds))->pluck('id')->map(fn($id) => (int) $id)->toArray();
        $validOptionIds = \App\Models\QuestionOption::whereIn('id', $allOptionIds)->pluck('id')->toArray();

        foreach ($request->answers as $answer) {
            if (empty($answer['question_id']) || !in_array((int) $answer['question_id'], $validQuestionIds, true)) {
                \Illuminate\Support\Facades\Log::warning("OrderController::store skipping non-existent question_id", ['order_id' => $order->id, 'question_id' => $answer['question_id'] ?? null]);
                continue;
            }
            $optionIds = is_array($answer['option_id'] ?? null) ? $answer['option_id'] : [$answer['option_id'] ?? null];

            // لو مفيش option_id → الإجابة عبارة عن value نصية (سؤال حر)
            if (empty(array_filter($optionIds))) {
                $details[] = OrderDetails::create([
                    'order_id' => $order->id,
                    'question_id' => $answer['question_id'],
                    'option_id' => null,
                    'sub_option_id' => (isset($answer['sub_option_id']) && in_array($answer['sub_option_id'], $validOptionIds)) ? $answer['sub_option_id'] : null,
                    'value' => $answer['value'] ?? null,
                    'price' => $answer['price'] ?? null,
                    'status' => $answer['status'] ?? 1,
                    'stageing' => $answer['stageing'] ?? null,
                ]);
                continue;
            }

            $createdAnyForAnswer = false;
            foreach ($optionIds as $optionId) {
                if ($optionId === null || !in_array($optionId, $validOptionIds))
                    continue;

                $details[] = OrderDetails::create([
                    'order_id' => $order->id,
                    'question_id' => $answer['question_id'],
                    'option_id' => $optionId,
                    'sub_option_id' => (isset($answer['sub_option_id']) && in_array($answer['sub_option_id'], $validOptionIds)) ? $answer['sub_option_id'] : null,
                    'value' => $answer['value'] ?? null,
                    'price' => $answer['price'] ?? null,
                    'status' => $answer['status'] ?? 1,
                    'stageing' => $answer['stageing'] ?? null,
                ]);
                $createdAnyForAnswer = true;
            }

            // حماية: لو كان option_id غير موجود في question_options لكن العميل أرسل قيمة نصية في value (مثل اللون)، نحفظها بدل تجاهل السؤال بالكامل
            if (!$createdAnyForAnswer && isset($answer['value']) && trim((string) $answer['value']) !== '') {
                $details[] = OrderDetails::create([
                    'order_id' => $order->id,
                    'question_id' => $answer['question_id'],
                    'option_id' => null,
                    'sub_option_id' => (isset($answer['sub_option_id']) && in_array($answer['sub_option_id'], $validOptionIds)) ? $answer['sub_option_id'] : null,
                    'value' => $answer['value'],
                    'price' => $answer['price'] ?? null,
                    'status' => $answer['status'] ?? 1,
                    'stageing' => $answer['stageing'] ?? null,
                ]);
            }
        }

        $rateTypeAnswer = $order->details()
            ->whereHas('question', function ($q) {
                $q->where('type', 'rateTypeSelection');
            })
            ->first();


        $totalPrice = 0;
        $createImageAi = $request->has('create_image_ai')
            ? ($request->boolean('create_image_ai') || $request->input('create_image_ai') == 1)
            : (bool) $order->create_image_ai;

        if ($rateTypeAnswer && $rateTypeAnswer->option) {
            $totalPrice = (float) $rateTypeAnswer->option->price;
        }

        // إذا طلب العميل توليد صورة بالذكاء الاصطناعي (create_image_ai) أو لم يقم برفع أي صورة، يضاف 5 ريال لسعر الباقة
        $hasNoImages = !$request->hasFile('images') || count($request->file('images')) === 0;
        if ($createImageAi || $hasNoImages) {
            $totalPrice += (float) env('IMAGE_GENERATION_FEE', 5);
        }

        $order->update(['total_price' => $totalPrice]);
        $images = [];
        $files = [];

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $file) {
                $path = $file->store('orders/' . $order->id . '/images', 'public');
                $images[] = Storage::url($path);

                OrderFiles::create([
                    'order_id' => $order->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'type' => 'image',
                ]);
            }
        }

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                $path = $file->store('orders/' . $order->id . '/files', 'public');
                $files[] = Storage::url($path);

                OrderFiles::create([
                    'order_id' => $order->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'type' => 'file',
                ]);
            }
        }

        $responseAnswers = collect($details)->map(function ($d) {
            return [
                'question_id' => $d->question_id,
                'option_id' => $d->option_id,
                'sub_option_id' => $d->sub_option_id,
                'value' => $d->value,
                'price' => $d->price,
                'status' => $d->status,
                'stageing' => $d->stageing,
            ];
        });
        $rateTypeAnswer = $order->details()
            ->whereHas('question', function ($q) {
                $q->where('type', 'rateTypeSelection');
            })
            ->first();

        // قراءة القيمة من الخيار أو value مباشر
        $evaluationType = $rateTypeAnswer?->option?->badge // badge = 'ai', 'expert', 'best'
            ?? $rateTypeAnswer?->value;
        return response()->json([
            'status' => true,
            'order' => [
                'id' => $order->id,
                'user_id' => $order->user_id,
                'status' => $order->status,
                'thamn_by' => $evaluationType,
                'total_price' => $totalPrice,
                'pricing_mode' => $order->pricing_mode,
                'sale_terms_accepted' => (bool) $order->sale_terms_accepted,
                'files' => OrderFiles::where('order_id', $order->id)
                    ->where('type', 'file')
                    ->get()
                    ->map(function ($file) {
                        return [
                            'id' => $file->id,
                            'name' => $file->file_name,
                            'url' => full_url($file->file_path),
                        ];
                    }),

                'images' => OrderFiles::where('order_id', $order->id)
                    ->where('type', 'image')
                    ->get()
                    ->map(function ($file) {
                        return [
                            'id' => $file->id,
                            'name' => $file->file_name,
                            'url' => full_url($file->file_path),
                        ];
                    }),
                'answers' => $responseAnswers,
            ],
        ]);
    }


    public function update(Request $request, $orderId)
    {
        $user = $request->user();
        $originalOrder = Order::where('id', $orderId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $request->validate([
            'isUpdate' => 'required|boolean',
            'status' => 'nullable|string',
            'answers' => 'required|array',
            'answers.*.question_id' => 'nullable|integer',
            'answers.*.option_id' => 'nullable',
            'answers.*.sub_option_id' => 'nullable',
            'answers.*.value' => 'nullable|string',
            'answers.*.price' => 'nullable|numeric',
            'answers.*.status' => 'nullable|integer',
            'answers.*.stageing' => 'nullable|integer',
            'oldImages' => 'nullable|array',
            'oldFiles' => 'nullable|array',
            'create_image_ai' => 'nullable|boolean',
        ]);

        $isUpdate = filter_var($request->isUpdate, FILTER_VALIDATE_BOOLEAN);
        $createImageAi = $request->has('create_image_ai')
            ? ($request->boolean('create_image_ai') || $request->input('create_image_ai') == 1)
            : (bool) $originalOrder->create_image_ai;

        if ($isUpdate) {
            $order = $originalOrder;

            $newStatus = $request->has('status') ? $request->status : $order->status;
            // حماية: منع نقل الطلب إلى 'قيد التثمين' قبل تأكيد الدفع الفعلي
            if (in_array($newStatus, ['beingEstimated', 'beingReEstimated'])) {
                $hasCompletedPayment = $order->payments()->where('status', 'orderReceived')->exists();
                if (!$hasCompletedPayment) {
                    $newStatus = 'notPaid';
                }
            }

            $order->update([
                'status' => $newStatus,
                'payload' => json_encode($request->answers),
                'sale_terms_accepted' => $request->has('sale_terms_accepted') ? $request->boolean('sale_terms_accepted') : true,
                'create_image_ai' => $createImageAi,
            ]);

            // Handle deleted files (those not in oldImages/oldFiles)
            $oldImageIds = $request->get('oldImages', []);
            $oldFileIds = $request->get('oldFiles', []);

            // Images
            $imagesToDelete = OrderFiles::where('order_id', $order->id)
                ->where('type', 'image')
                ->whereNotIn('id', $oldImageIds)
                ->get();
            foreach ($imagesToDelete as $file) {
                Storage::disk('public')->delete($file->file_path);
                $file->delete();
            }

            // Files
            $filesToDelete = OrderFiles::where('order_id', $order->id)
                ->where('type', 'file')
                ->whereNotIn('id', $oldFileIds)
                ->get();
            foreach ($filesToDelete as $file) {
                Storage::disk('public')->delete($file->file_path);
                $file->delete();
            }

            // Clear old details
            OrderDetails::where('order_id', $order->id)->delete();
        } else {
            // Create NEW order
            $order = Order::create([
                'user_id' => $user->id,
                'category_id' => $originalOrder->category_id,
                'status' => $request->status ?? 0,
                'payload' => json_encode($request->answers),
            ]);

            // Copy preserved files
            $oldImageIds = $request->get('oldImages', []);
            $oldFileIds = $request->get('oldFiles', []);

            $preservedImages = OrderFiles::where('order_id', $originalOrder->id)
                ->whereIn('id', $oldImageIds)
                ->get();
            foreach ($preservedImages as $file) {
                OrderFiles::create([
                    'order_id' => $order->id,
                    'file_name' => $file->file_name,
                    'file_path' => $file->file_path,
                    'type' => 'image',
                ]);
            }

            $preservedFiles = OrderFiles::where('order_id', $originalOrder->id)
                ->whereIn('id', $oldFileIds)
                ->get();
            foreach ($preservedFiles as $file) {
                OrderFiles::create([
                    'order_id' => $order->id,
                    'file_name' => $file->file_name,
                    'file_path' => $file->file_path,
                    'type' => 'file',
                ]);
            }
        }

        $totalPrice = 0;
        $details = [];

        // Validate question_ids and option_ids upfront to prevent foreign key constraint violations or crashes from stale/deleted cached questions
        $allQuestionIds = [];
        $allOptionIds = [];
        foreach ($request->answers as $answer) {
            if (!empty($answer['question_id'])) {
                $allQuestionIds[] = (int) $answer['question_id'];
            }
            $opt = $answer['option_id'] ?? null;
            if (is_array($opt)) {
                $allOptionIds = array_merge($allOptionIds, $opt);
            } elseif ($opt !== null) {
                $allOptionIds[] = $opt;
            }
            $subOpt = $answer['sub_option_id'] ?? null;
            if ($subOpt !== null) {
                $allOptionIds[] = $subOpt;
            }
        }
        $validQuestionIds = \App\Models\Question::whereIn('id', array_unique($allQuestionIds))->pluck('id')->map(fn($id) => (int) $id)->toArray();
        $validOptionIds = \App\Models\QuestionOption::whereIn('id', $allOptionIds)->pluck('id')->toArray();

        foreach ($request->answers as $answer) {
            if (empty($answer['question_id']) || !in_array((int) $answer['question_id'], $validQuestionIds, true)) {
                \Illuminate\Support\Facades\Log::warning("OrderController::update skipping non-existent question_id", ['order_id' => $order->id, 'question_id' => $answer['question_id'] ?? null]);
                continue;
            }
            $optionIds = is_array($answer['option_id'] ?? null)
                ? $answer['option_id']
                : [$answer['option_id'] ?? null];

            // لو مفيش option_id → الإجابة عبارة عن value نصية (سؤال حر)
            if (empty(array_filter($optionIds))) {
                $details[] = OrderDetails::create([
                    'order_id' => $order->id,
                    'question_id' => $answer['question_id'],
                    'option_id' => null,
                    'sub_option_id' => (isset($answer['sub_option_id']) && in_array($answer['sub_option_id'], $validOptionIds)) ? $answer['sub_option_id'] : null,
                    'value' => $answer['value'] ?? null,
                    'price' => $answer['price'] ?? null,
                    'status' => $answer['status'] ?? 1,
                    'stageing' => $answer['stageing'] ?? null,
                ]);
                $totalPrice += floatval($answer['price'] ?? 0);
                continue;
            }

            foreach ($optionIds as $optionId) {
                if ($optionId === null || !in_array($optionId, $validOptionIds)) {
                    continue;
                }

                $details[] = OrderDetails::create([
                    'order_id' => $order->id,
                    'question_id' => $answer['question_id'],
                    'option_id' => $optionId,
                    'sub_option_id' => (isset($answer['sub_option_id']) && in_array($answer['sub_option_id'], $validOptionIds)) ? $answer['sub_option_id'] : null,
                    'value' => $answer['value'] ?? null,
                    'price' => $answer['price'] ?? null,
                    'status' => $answer['status'] ?? 1,
                    'stageing' => $answer['stageing'] ?? null,
                ]);

                $totalPrice += floatval($answer['price'] ?? 0);
            }
        }

        $order->update(['total_price' => $totalPrice]);

        // Upload NEW files
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $file) {
                $path = $file->store('orders/' . $order->id . '/images', 'public');
                OrderFiles::create([
                    'order_id' => $order->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'type' => 'image',
                ]);
            }
        }

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                $path = $file->store('orders/' . $order->id . '/files', 'public');
                OrderFiles::create([
                    'order_id' => $order->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'type' => 'file',
                ]);
            }
        }

        $rateTypeAnswer = $order->details()
            ->whereHas('question', function ($q) {
                $q->where('type', 'rateTypeSelection');
            })
            ->first();

        $totalPrice = 0;
        $createImageAi = $request->has('create_image_ai')
            ? ($request->boolean('create_image_ai') || $request->input('create_image_ai') == 1)
            : (bool) $order->create_image_ai;

        if ($rateTypeAnswer && $rateTypeAnswer->option) {
            $totalPrice = (float) $rateTypeAnswer->option->price;
        }

        $hasNoImages = OrderFiles::where('order_id', $order->id)->where('type', 'image')->count() === 0;
        if ($createImageAi || $hasNoImages) {
            $totalPrice += (float) env('IMAGE_GENERATION_FEE', 5);
        }

        $order->update(['total_price' => $totalPrice]);

        $responseAnswers = collect($details)->map(function ($d) {
            return [
                'question_id' => $d->question_id,
                'option_id' => $d->option_id,
                'sub_option_id' => $d->sub_option_id,
                'value' => $d->value,
                'price' => $d->price,
                'status' => $d->status,
                'stageing' => $d->stageing,
            ];
        });

        return response()->json([
            'status' => true,
            'order' => [
                'id' => $order->id,
                'user_id' => $order->user_id,
                'status' => $order->status,
                'total_price' => $totalPrice,
                'files' => OrderFiles::where('order_id', $order->id)
                    ->where('type', 'file')
                    ->get()
                    ->map(fn($file) => [
                        'id' => $file->id,
                        'name' => $file->file_name,
                        'url' => full_url($file->file_path),
                    ]),
                'images' => OrderFiles::where('order_id', $order->id)
                    ->where('type', 'image')
                    ->get()
                    ->map(fn($file) => [
                        'id' => $file->id,
                        'name' => $file->file_name,
                        'url' => full_url($file->file_path),
                    ]),
                'answers' => $responseAnswers,
            ]
        ]);
    }

    public function show(Request $request, $orderId)
    {
        $rawLang = strtolower($request->query('lang') ?? $request->header('Accept-Language', 'ar'));
        $lang = str_starts_with($rawLang, 'en') ? 'en' : 'ar';

        $order = Order::with([
            'details.question.step',
            'details.option',
            'files',
            'category'
        ])
            ->where('id', $orderId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        /*
        |--------------------------------------------------------------------------
        | TITLE
        |--------------------------------------------------------------------------
        */
        $title = $lang === 'ar'
            ? ($order->category?->name_ar ?? $order->category?->name_en ?? 'طلب تقييم')
            : ($order->category?->name_en ?? $order->category?->name_ar ?? 'Valuation Order');

        /*
        |--------------------------------------------------------------------------
        | IMAGES
        |--------------------------------------------------------------------------
        */
        $images = $order->files
            ->where('type', 'image')
            ->map(fn($file) => full_url($file->file_path))
            ->values();

        /*
        |--------------------------------------------------------------------------
        | IS IN MARKET
        |--------------------------------------------------------------------------
        */
        $isInMarket = $order->status === 'sent_to_market';

        /*
        |--------------------------------------------------------------------------
        | GROUP DETAILS FOR UI
        |--------------------------------------------------------------------------
        */
        $groups = [];
        foreach ($order->details as $detail) {
            if (!$detail->question) {
                continue;
            }


            $question_steps = QuestionStep::find($detail->question->step);
            $groupId = $detail->stageing ?? 0;
            $groupTitle = $lang === 'ar'
                ? ($question_steps?->name_ar ?? $question_steps?->name_en ?? 'تفاصيل')
                : ($question_steps?->name_en ?? $question_steps?->name_ar ?? 'Details');

            if (!isset($groups[$groupId])) {
                $groups[$groupId] = [
                    'id' => intval($groupId),
                    'label' => $groupTitle,
                    'items' => []
                ];
            }

            $label = $lang === 'ar'
                ? ($detail->question->question_ar ?? $detail->question->question_en)
                : ($detail->question->question_en ?? $detail->question->question_ar);

            $value = $lang === 'ar'
                ? ($detail->option?->option_ar ?? $detail->option?->option_en ?? $detail->value)
                : ($detail->option?->option_en ?? $detail->option?->option_ar ?? $detail->value);

            if ($detail->question->type === 'rateTypeSelection' && $detail->option?->badge) {
                $badge = $detail->option->badge;
                if ($badge === 'best') {
                    $value = $lang === 'ar' ? 'هجين' : 'Hybrid';
                } elseif ($badge === 'expert') {
                    $value = $lang === 'ar' ? 'خبير' : 'Expert';
                } elseif ($badge === 'ai') {
                    $value = $lang === 'ar' ? 'ذكي' : 'Smart';
                }
            }

            $groups[$groupId]['items'][] = [
                'id' => $detail->id,
                'label' => $label,
                'value' => $value,
            ];
        }

        $isUnpaidOrCancelled = in_array($order->status, ['notPaid', 'inComplete', 'cancelled', 'failed', '0']) || empty($order->status);
        $isReEvaluated = ($order->re_evaluation_count > 0 || !empty($order->objected_at)) && !$isUnpaidOrCancelled;
        $isReEvaluating = (
            $order->status === 'beingReEstimated'
            || ($isReEvaluated && !$order->expert_evaluated && !in_array($order->status, ['reEstimated', 'completed', 'notPaid', 'inComplete', 'cancelled', 'failed', '0']))
        ) && !$isUnpaidOrCancelled;
        $isWithin24Hours = $order->evaluated_at ? ($order->evaluated_at->diffInHours(now()) <= 24) : false;
        $canReEvaluate = (
            !$isReEvaluating
            && $order->re_evaluation_count == 0
            && empty($order->objected_at)
            && !empty($order->evaluated_at)
            && $isWithin24Hours
            && in_array($order->status, ['estimated', 'evaluated', 'completed'])
        );
        $reEvaluationStatus = 'not_allowed';
        if ($isReEvaluating) {
            $reEvaluationStatus = 'in_progress';
        } elseif ($isReEvaluated) {
            $reEvaluationStatus = 'completed';
        } elseif ($canReEvaluate) {
            $reEvaluationStatus = 'available';
        } elseif (!empty($order->evaluated_at) && !$isWithin24Hours) {
            $reEvaluationStatus = 'expired';
        }

        return response()->json([
            'status' => true,
            'order' => [
                'id' => $order->id,
                'title' => $title,
                'status' => $order->status,
                'total_price' => $order->total_price,
                'isInMarket' => $isInMarket,
                'image' => $images->first(),
                'images' => $images,
                'details' => array_values($groups),
                'is_re_evaluating' => (bool) $isReEvaluating,
                'is_under_re_evaluation' => (bool) $isReEvaluating,
                'is_reestimating' => (bool) $isReEvaluating,
                'can_re_evaluate' => (bool) $canReEvaluate,
                'can_object' => (bool) $canReEvaluate,
                're_evaluation_status' => $reEvaluationStatus,
                'is_re_evaluated' => (bool) $isReEvaluated,
                'create_image_ai' => (bool) $order->create_image_ai,
            ]
        ]);
    }


    public function destroy(Request $request, $orderId)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $order = Order::where('id', $orderId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $order->delete(); // soft delete

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم حذف الطلب بنجاح' : 'Order deleted successfully'
        ]);
    }

    public function cancel(Request $request, $orderId)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $order = Order::where('id', $orderId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $order->update([
            'status' => 'cancelled'
        ]);

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إلغاء الطلب بنجاح' : 'Order cancelled successfully'
        ]);
    }

    public function getOrders(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $query = Order::where('user_id', Auth::id())->where("status", "!=", "in_market")
            ->with([
                'category',
                'details.option',
                'files'
            ]);

        // Status groups mapping
        $statusGroups = [
            'inPricing' => ['beingEstimated', 'beingReEstimated'],
            'priced' => ['estimated', 'estimatedAndStored', 'reEstimated'],
            'incompleteOrCancelled' => ['inComplete', 'notPaid', 'cancelled'],
        ];
        $validStatuses = collect($statusGroups)->flatten()->unique()->toArray();

        // ========================== Filter ==========================
        if ($request->filled('statsCategory')) {
            if (!array_key_exists($request->statsCategory, $statusGroups)) {
                return response()->json([
                    'status' => false,
                    'message' => $lang === 'ar' ? 'تصنيف الحالة غير صالح' : 'Invalid statsCategory'
                ], 400);
            }
            if ($request->statsCategory === 'inPricing') {
                $query->whereIn('status', $statusGroups['inPricing'])
                    ->where(function ($q) {
                        $q->where('expert_evaluated', 0)->orWhereNull('expert_evaluated');
                    });
            } elseif ($request->statsCategory === 'priced') {
                $query->where(function ($q) use ($statusGroups) {
                    $q->whereIn('status', $statusGroups['priced'])
                        ->orWhere(function ($q2) use ($statusGroups) {
                            $q2->whereIn('status', $statusGroups['inPricing'])
                                ->where('expert_evaluated', 1);
                        });
                });
            } else {
                $query->whereIn('status', $statusGroups[$request->statsCategory]);
            }
        } elseif ($request->filled('status')) {
            if (!in_array($request->status, $validStatuses)) {
                return response()->json([
                    'status' => false,
                    'message' => $lang === 'ar' ? 'الحالة غير صالحة' : 'Invalid status'
                ], 400);
            }
            if (in_array($request->status, $statusGroups['priced'])) {
                $query->where(function ($q) use ($request, $statusGroups) {
                    $q->where('status', $request->status)
                        ->orWhere(function ($q2) use ($request, $statusGroups) {
                            // إذا بحث عن estimated، نجيب له كمان ال beingEstimated لو اتقيم
                            if ($request->status === 'estimated') {
                                $q2->where('status', 'beingEstimated')->where('expert_evaluated', 1);
                            } elseif ($request->status === 'reEstimated') {
                                $q2->where('status', 'beingReEstimated')->where('expert_evaluated', 1);
                            }
                        });
                });
            } elseif (in_array($request->status, $statusGroups['inPricing'])) {
                $query->where('status', $request->status)
                    ->where(function ($q) {
                        $q->where('expert_evaluated', 0)->orWhereNull('expert_evaluated');
                    });
            } else {
                $query->where('status', $request->status);
            }
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        // ========================== Pagination ==========================
        $perPage = (int) $request->get('per_page', $request->get('limit', 15));
        $paginate = $request->boolean('paginate', true);
        if ($request->has('all') && $request->boolean('all')) {
            $paginate = false;
        }

        if ($paginate && $perPage > 0) {
            $paginatedOrders = $query->latest()->paginate($perPage);
            $items = $paginatedOrders->getCollection();
        } else {
            $paginatedOrders = null;
            $items = $query->latest()->get();
        }

        // ========================== Map response ==========================
        $mappedOrders = $items->map(function ($order) use ($lang) {
            $titleParts = [];

            $categoryName = $lang === 'ar'
                ? ($order->category?->name_ar ?? $order->category?->name_en)
                : ($order->category?->name_en ?? $order->category?->name_ar);
            if ($categoryName)
                $titleParts[] = $categoryName;

            $detailValues = $order->details
                ->map(function ($d) use ($lang) {
                    $val = $lang === 'ar'
                        ? ($d->option?->option_ar ?? $d->option?->option_en ?? $d->value)
                        : ($d->option?->option_en ?? $d->option?->option_ar ?? $d->value);

                    if ($d->question && $d->question->type === 'rateTypeSelection' && $d->option?->badge) {
                        $badge = $d->option->badge;
                        if ($badge === 'best')
                            $val = $lang === 'ar' ? 'هجين' : 'Hybrid';
                        elseif ($badge === 'expert')
                            $val = $lang === 'ar' ? 'خبير' : 'Expert';
                        elseif ($badge === 'ai')
                            $val = $lang === 'ar' ? 'ذكي' : 'Smart';
                    }
                    return $val;
                })
                ->filter()
                ->unique()
                ->values()
                ->take(2)
                ->toArray();

            $titleParts = array_merge($titleParts, $detailValues);
            if (empty($titleParts))
                $titleParts[] = $lang === 'ar' ? "طلب {$order->id}" : "Order {$order->id}";

            $files = $order->files
                ->where('type', 'file')
                ->map(fn($f) => ['url' => full_url($f->file_path)])
                ->values();

            $images = $order->files
                ->where('type', 'image')
                ->map(fn($f) => [
                    'id' => $f->id,
                    'name' => $f->file_name,
                    'url' => full_url($f->file_path)
                ])
                ->values();

            $mappedStatus = $order->status;
            if ($order->expert_evaluated && !in_array($order->status, ['notPaid', 'inComplete', 'cancelled', 'failed', '0'])) {
                if ($mappedStatus === 'beingEstimated')
                    $mappedStatus = 'estimated';
                if ($mappedStatus === 'beingReEstimated')
                    $mappedStatus = 'reEstimated';
            }

            return [
                'id' => $order->id,
                'user_id' => $order->user_id,
                'category_id' => $order->category_id,
                'status' => $mappedStatus,
                'pricing_mode' => $order->pricing_mode ?? 'valuation_only',
                'sale_terms_accepted' => (bool) $order->sale_terms_accepted,
                'total_price' => $order->total_price,
                'payload' => $order->payload,
                'created_at' => $order->created_at,
                'updated_at' => $order->updated_at,
                'ai_min_price' => $order->ai_min_price,
                'ai_max_price' => $order->ai_max_price,
                'ai_price' => $order->ai_price,
                'ai_confidence' => $order->ai_confidence,
                'ai_reasoning' => $order->ai_reasoning,
                'expert_id' => $order->expert_id,
                'expert_evaluated' => $order->expert_evaluated,
                'expert_price' => $order->expert_price,
                'thamn_price' => $order->thamn_price,
                'thamn_reasoning' => $order->thamn_reasoning,
                'expert_reasoning' => $order->expert_reasoning,
                'thamn_by' => $order->thamn_by,
                'thamn_at' => $order->thamn_at,
                'deleted_at' => $order->deleted_at,
                'is_re_evaluated' => $order->re_evaluation_count > 0,

                'title' => implode(' - ', $titleParts),
                'category' => $order->category,
                'isInMarket' => $order->status === 'sent_to_market',
                'image' => $images->first()['url'] ?? null,
                'images' => $images,
                'files' => $files,
            ];
        });

        $response = [
            'status' => true,
            'orders' => $mappedOrders,
            'data'   => $mappedOrders,
        ];

        if ($paginatedOrders) {
            $response['pagination'] = [
                'current_page' => $paginatedOrders->currentPage(),
                'last_page'    => $paginatedOrders->lastPage(),
                'per_page'     => $paginatedOrders->perPage(),
                'total'        => $paginatedOrders->total(),
                'has_more'     => $paginatedOrders->hasMorePages(),
            ];
            $response['meta'] = [
                'current_page' => $paginatedOrders->currentPage(),
                'last_page'    => $paginatedOrders->lastPage(),
                'per_page'     => $paginatedOrders->perPage(),
                'total'        => $paginatedOrders->total(),
            ];
            $response['links'] = [
                'first' => $paginatedOrders->url(1),
                'last'  => $paginatedOrders->url($paginatedOrders->lastPage()),
                'prev'  => $paginatedOrders->previousPageUrl(),
                'next'  => $paginatedOrders->nextPageUrl(),
            ];
        }

        return response()->json($response);
    }


    public function result(Request $request, $orderId)
    {
        $rawLang = strtolower($request->query('lang') ?? $request->header('Accept-Language', 'ar'));
        $lang = str_starts_with($rawLang, 'en') ? 'en' : 'ar';

        $order = Order::with([
            'details.question',
            'details.option',
            'category',
            'files',
            'expert', // لجلب رقم عضوية الخبير المعتمِد
            'aiValuationRating', // لتقييم الذكاء الاصطناعي
        ])
            ->where('id', $orderId)
            ->firstOrFail();

        /* ===================== CATEGORY ===================== */
        $category = $lang === 'ar'
            ? ($order->category?->name_ar ?? $order->category?->name_en ?? '')
            : ($order->category?->name_en ?? $order->category?->name_ar ?? '');

        /* ===================== DESCRIPTION ===================== */
        $year = null;
        $condition = null;

        foreach ($order->details as $detail) {
            if (!$detail->question) {
                continue;
            }

            switch ($detail->question->type) {
                case 'year':
                    $year = $detail->value
                        ?? ($lang === 'ar'
                            ? ($detail->option?->option_ar ?? $detail->option?->option_en)
                            : ($detail->option?->option_en ?? $detail->option?->option_ar));
                    break;

                case 'condition':
                    $condition = $lang === 'ar'
                        ? ($detail->option?->option_ar ?? $detail->option?->option_en ?? $detail->value)
                        : ($detail->option?->option_en ?? $detail->option?->option_ar ?? $detail->value);
                    break;
            }
        }

        $description = trim(implode(' ', array_filter([
            $category,
            $year,
            $condition ? "– {$condition}" : null,
        ])));

        /* ===================== MAIN IMAGE ===================== */
        $imageFile = $order->files->firstWhere('type', 'image');
        $image = $imageFile ? full_url($imageFile->file_path) : '';


        /* ===================== IMAGES & FILES ===================== */
        $images = $order->files
            ->where('type', 'image')
            ->map(fn($f) => [
                'id' => $f->id,
                'name' => $f->file_name,
                'url' => full_url($f->file_path)
            ])
            ->values();

        $files = $order->files
            ->where('type', 'file')
            ->map(fn($f) => [
                'id' => $f->id,
                'name' => $f->file_name,
                'url' => full_url($f->file_path)
            ])
            ->values();

        /* ===================== PRICES ===================== */
        // Priority: thamn (best) → expert → AI
        if ($order->thamn_price) {
            $priceAvg = (float) $order->thamn_price;
            $priceHighest = $order->thamn_max_price ? (float) $order->thamn_max_price : null;
            $priceLowest = $order->thamn_min_price ? (float) $order->thamn_min_price : null;
        } elseif ($order->expert_price) {
            $priceAvg = (float) $order->expert_price;
            $priceHighest = $order->expert_max_price ? (float) $order->expert_max_price : null;
            $priceLowest = $order->expert_min_price ? (float) $order->expert_min_price : null;
        } elseif ($order->ai_price) {
            $priceAvg = (float) $order->ai_price;
            $priceHighest = $order->ai_max_price ? (float) $order->ai_max_price : null;
            $priceLowest = $order->ai_min_price ? (float) $order->ai_min_price : null;
        } else {
            $priceAvg = 0;
            $priceHighest = null;
            $priceLowest = null;
        }

        // حماية: لو الحد الأدنى أو الأعلى مفقود أو صفر أو غير منطقي بينما السعر موجود، نحسبهما بالفجوة القياسية (±7%)
        if ($priceAvg > 0) {
            if (empty($priceLowest) || $priceLowest > $priceAvg || $priceLowest < $priceAvg * 0.5) {
                $priceLowest = (float) round($priceAvg * 0.93);
            }
            if (empty($priceHighest) || $priceHighest < $priceAvg || $priceHighest > $priceAvg * 1.5) {
                $priceHighest = (float) round($priceAvg * 1.07);
            }
        }

        $prices = [
            'highest' => $priceHighest,
            'average' => $priceAvg,
            'lowest' => $priceLowest,
        ];

        /* ===================== DETAILS ===================== */
        $details = [];

        foreach ($order->details as $detail) {
            if (!$detail->question) {
                continue;
            }

            $title = $lang === 'ar'
                ? ($detail->question->question_ar ?? $detail->question->question_en)
                : ($detail->question->question_en ?? $detail->question->question_ar);

            $value = $lang === 'ar'
                ? ($detail->option?->option_ar ?? $detail->option?->option_en ?? $detail->value)
                : ($detail->option?->option_en ?? $detail->option?->option_ar ?? $detail->value);

            if ($detail->question->type === 'rateTypeSelection' && $detail->option?->badge) {
                $badge = $detail->option->badge;
                if ($badge === 'best') {
                    $value = $lang === 'ar' ? 'هجين' : 'Hybrid';
                } elseif ($badge === 'expert') {
                    $value = $lang === 'ar' ? 'خبير' : 'Expert';
                } elseif ($badge === 'ai') {
                    $value = $lang === 'ar' ? 'ذكي' : 'Smart';
                }
            }

            if ($title && $value) {
                $details[] = [
                    'title' => $title,
                    'value' => (string) $value,
                ];
            }
        }
        // إظهار التحليل الوصفي للذكاء الاصطناعي في البطاقة لجميع الباقات (والمختلف فقط من يحرر القيم السعرية)
        $reasoningText = !empty($order->ai_reasoning)
            ? $order->ai_reasoning
            : ($order->thamn_reasoning ?? $order->expert_reasoning ?? '');

        // If the text doesn't already contain explicit HTML tags, format it using Markdown to HTML
        if (!preg_match('/<[a-z][\s\S]*>/i', $reasoningText)) {
            $reasoning = (string) \Illuminate\Support\Str::markdown($reasoningText);
        } else {
            $reasoning = $reasoningText;
        }

        $aiValuationRatings = [];
        if ($order->evaluation_type === 'ai' && $order->expert_evaluated && $order->ai_valuation_rating_id) {
            $allRatings = \App\Models\AiValuationRating::where('is_active', true)->get();
            foreach ($allRatings as $rating) {
                $aiValuationRatings[] = [
                    'id' => $rating->id,
                    'name' => $lang === 'ar' ? $rating->name_ar : ($rating->name_en ?: $rating->name_ar),
                    'subtitle' => $lang === 'ar' ? ($rating->subtitle_ar ?: '') : ($rating->subtitle_en ?: ($rating->subtitle_ar ?: '')),
                    'subtitle_ar' => $rating->subtitle_ar,
                    'subtitle_en' => $rating->subtitle_en,
                    'color' => $rating->color,
                    'icon' => $rating->icon ? full_url($rating->icon) : null,
                    'selectedByExpert' => $rating->id === $order->ai_valuation_rating_id ? 1 : 0,
                ];
            }
        }

        /* ===================== RE-EVALUATION / OBJECTION STATUS ===================== */
        $isUnpaidOrCancelled = in_array($order->status, ['notPaid', 'inComplete', 'cancelled', 'failed', '0']) || empty($order->status);
        $isReEvaluated = ($order->re_evaluation_count > 0 || !empty($order->objected_at)) && !$isUnpaidOrCancelled;

        // هل الطلب قيد إعادة التثمين حالياً؟ (جاري إعادة التثمين ولم ينتهِ بعد)
        $isReEvaluating = (
            $order->status === 'beingReEstimated'
            || ($isReEvaluated && !$order->expert_evaluated && !in_array($order->status, ['reEstimated', 'completed', 'notPaid', 'inComplete', 'cancelled', 'failed', '0']))
        ) && !$isUnpaidOrCancelled;

        $mappedStatus = $order->status;
        if ($isUnpaidOrCancelled) {
            $mappedStatus = $order->status;
        } elseif ($isReEvaluating) {
            $mappedStatus = 'beingReEstimated';
        } elseif ($order->expert_evaluated) {
            if ($mappedStatus === 'beingEstimated')
                $mappedStatus = 'estimated';
            if ($mappedStatus === 'beingReEstimated')
                $mappedStatus = 'reEstimated';
        }

        $isWithin24Hours = $order->evaluated_at ? ($order->evaluated_at->diffInHours(now()) <= 24) : false;

        // هل يتاح للعميل تقديم اعتراض / إعادة تثمين الآن؟
        $canReEvaluate = (
            !$isReEvaluating
            && $order->re_evaluation_count == 0
            && empty($order->objected_at)
            && !empty($order->evaluated_at)
            && $isWithin24Hours
            && in_array($order->status, ['estimated', 'evaluated', 'completed'])
        );

        $reEvaluationStatus = 'not_allowed';
        if ($isReEvaluating) {
            $reEvaluationStatus = 'in_progress';
        } elseif ($isReEvaluated) {
            $reEvaluationStatus = 'completed';
        } elseif ($canReEvaluate) {
            $reEvaluationStatus = 'available';
        } elseif (!empty($order->evaluated_at) && !$isWithin24Hours) {
            $reEvaluationStatus = 'expired';
        }

        /* ===================== EXPERT OPINION LABEL ===================== */
        $defaultLabelAr = 'رأي الخبير المعتمد';
        $defaultLabelEn = 'Certified Expert Opinion';
        $defaultSubtitleAr = 'لدى الهيئة السعودية للمقيمين المعتمدين';
        $defaultSubtitleEn = 'Accredited by the Saudi Authority for Accredited Valuers';

        $expertOpinionLabel = $lang === 'ar'
            ? ($order->category?->expert_opinion_label_ar ?: $defaultLabelAr)
            : ($order->category?->expert_opinion_label_en ?: ($order->category?->expert_opinion_label_ar ?: $defaultLabelEn));

        $expertOpinionSubtitle = $lang === 'ar'
            ? ($order->category?->expert_opinion_subtitle_ar ?: $defaultSubtitleAr)
            : ($order->category?->expert_opinion_subtitle_en ?: ($order->category?->expert_opinion_subtitle_ar ?: $defaultSubtitleEn));

        $rawAnswers = $order->details->map(function ($d) {
            return [
                'question_id' => $d->question_id,
                'option_id' => $d->option_id,
                'sub_option_id' => $d->sub_option_id,
                'value' => $d->value,
                'price' => $d->price,
                'status' => $d->status,
                'stageing' => $d->stageing,
            ];
        })->values();

        /* ===================== AI IMAGE & EXTRA FEE ===================== */
        $hasAiImage = $order->files->where('type', 'image')->filter(fn($f) => str_starts_with($f->file_name, 'ai_generated_'))->isNotEmpty();
        $isAiImageRequested = (bool) ($order->create_image_ai || $hasAiImage);
        $imageFee = $isAiImageRequested ? (float) env('IMAGE_GENERATION_FEE', 5) : 0.0;
        $imageFeeReason = $isAiImageRequested
            ? ($lang === 'ar' ? 'رسوم خدمة توليد صورة افتراضية مطابقة للسلعة بواسطة الذكاء الاصطناعي' : 'Fee for generating virtual product image via AI')
            : null;
        $imageFeeMessage = $isAiImageRequested
            ? ($lang === 'ar' ? "تمت إضافة {$imageFee} ريال مقابل توليد صورة افتراضية للسلعة بالذكاء الاصطناعي" : "Added {$imageFee} SAR for AI virtual product image generation")
            : null;

        $prices['image_generation_fee'] = $imageFee;
        $prices['image_generation_reason'] = $imageFeeReason;
        $prices['image_fee_reason'] = $imageFeeReason;
        $prices['create_image_ai'] = $isAiImageRequested;
        $prices['has_ai_image'] = $hasAiImage;

        /* ===================== RESPONSE ===================== */
        return response()->json([
            'id' => $order->id,
            'category_id' => $order->category_id,
            'category' => $category,
            'status' => $mappedStatus,
            'description' => $description,
            'image' => $image,
            'images' => $images,
            'files' => $files,
            'reasoning' => $reasoning,
            'prices' => $prices,
            'details' => $details,
            'answers' => $rawAnswers,
            'qrCode' => \Illuminate\Support\Facades\URL::signedRoute('valuation-order.pdf', ['order' => $order->id]),
            'created_at' => $order->created_at,
            // ─── مفاتيح إعادة التثمين والاعتراض لتطبيق الموبايل ───
            // 1. مفتاح يحدد هل الطلب حالياً قيد إعادة التثمين (In Progress)
            'is_re_evaluating' => (bool) $isReEvaluating,
            'is_under_re_evaluation' => (bool) $isReEvaluating,
            'is_reestimating' => (bool) $isReEvaluating,
            // 2. مفتاح يحدد هل يظهر زر إعادة التثمين / الاعتراض للعميل
            'can_re_evaluate' => (bool) $canReEvaluate,
            'can_object' => (bool) $canReEvaluate,
            // 3. حالة إعادة التثمين التفصيلية
            're_evaluation_status' => $reEvaluationStatus,
            // 4. هل تم/سبق إعادة تثمينه
            'is_re_evaluated' => (bool) $isReEvaluated,
            're_evaluation_terms' => 'يتاح لك الاحتجاج وإعادة التثمين مرة واحدة فقط. الغاية من التثمين ليس الحكم النهائي للسلعة في البيع والشراء بل هو تصور تقديري فقط بناءً على المدخلات، ولا يبنى عليه أحكام بيع السلعة.',
            'objection_reasons' => \App\Models\ObjectionReason::getFormattedData($lang),
            'objection_reason' => $order->objection_reason,
            'objection_admin_reply' => $order->objection_admin_reply,
            'objection_replied_at' => $order->objection_replied_at,
            'objected_at' => $order->objected_at,
            // ─── بيانات ورسوم صورة الذكاء الاصطناعي ───
            'create_image_ai' => $isAiImageRequested,
            'has_ai_image' => $hasAiImage,
            'image_generation_fee' => $imageFee,
            'image_generation_reason' => $imageFeeReason,
            'image_generation_message' => $imageFeeMessage,
            'image_fee_reason' => $imageFeeReason,
            // مسمى / عنوان رأي الخبير المعتمد المخصص لكل فئة
            'expert_opinion_label' => $expertOpinionLabel,
            'expert_opinion_label_ar' => $order->category?->expert_opinion_label_ar ?: 'رأي الخبير المعتمد',
            'expert_opinion_label_en' => $order->category?->expert_opinion_label_en ?: 'Certified Expert Opinion',
            'expert_opinion_subtitle' => $expertOpinionSubtitle,
            'expert_opinion_subtitle_ar' => $order->category?->expert_opinion_subtitle_ar ?: $defaultSubtitleAr,
            'expert_opinion_subtitle_en' => $order->category?->expert_opinion_subtitle_en ?: $defaultSubtitleEn,
            // رقم عضوية الخبير الذي اعتمد التثمين أو أكّد الـ AI
            'expert_membership_number' => $order->expert?->membership_number ?? null,
            'ai_valuation_ratings' => $aiValuationRatings,
        ]);
    }

    public function generatePdf(Request $request, $orderId)
    {
        $order = \App\Models\Order::with([
            'details.question',
            'details.option',
            'category',
            'files',
            'user'
        ])->findOrFail($orderId);

        /* ===================== CATEGORY ===================== */
        $category = $order->category?->name_ar
            ?? $order->category?->name_en
            ?? '';

        /* ===================== PRICES ===================== */
        $evalType = $order->evaluation_type;
        $prices = [
            'highest' => null,
            'average' => 0.0,
            'lowest' => null,
        ];

        if ($evalType === 'expert') {
            $prices['highest'] = $order->expert_max_price ? (float) $order->expert_max_price : null;
            $prices['lowest'] = $order->expert_min_price ? (float) $order->expert_min_price : null;
            $prices['average'] = (float) ($order->expert_price ?? 0);
        } elseif ($evalType === 'best') {
            $prices['highest'] = $order->thamn_max_price ? (float) $order->thamn_max_price : null;
            $prices['lowest'] = $order->thamn_min_price ? (float) $order->thamn_min_price : null;
            $prices['average'] = (float) ($order->thamn_price ?? 0);
        } else { // ai
            $prices['highest'] = $order->ai_max_price ? (float) $order->ai_max_price : null;
            $prices['lowest'] = $order->ai_min_price ? (float) $order->ai_min_price : null;
            $prices['average'] = (float) ($order->ai_price ?? 0);
        }

        /* ===================== DETAILS ===================== */
        $details = [];
        foreach ($order->details as $detail) {
            if (!$detail->question)
                continue;

            $title = $detail->question->question_ar
                ?? $detail->question->question_en;

            $value = $detail->option?->option_ar
                ?? $detail->option?->option_en
                ?? $detail->value;

            if ($detail->question->type === 'rateTypeSelection' && $detail->option?->badge) {
                $badge = $detail->option->badge;
                if ($badge === 'best')
                    $value = 'هجين';
                elseif ($badge === 'expert')
                    $value = 'خبير';
                elseif ($badge === 'ai')
                    $value = 'ذكي';
            }

            if ($title && $value) {
                $details[] = [
                    'title' => $title,
                    'value' => (string) $value,
                ];
            }
        }

        // إظهار التحليل الوصفي للذكاء الاصطناعي في البطاقة لجميع الباقات
        $reasoning = !empty($order->ai_reasoning)
            ? $order->ai_reasoning
            : ($order->thamn_reasoning ?? $order->expert_reasoning ?? '');

        /* ===================== CUSTOMER & PACKAGE & SERVICE PRICE ===================== */
        $customerName = $order->user ? trim($order->user->first_name . ' ' . $order->user->last_name) : 'عميل منصة ثمّن';

        $rateTypeAnswer = $order->details()->whereHas('question', function ($q) {
            $q->where('type', 'rateTypeSelection');
        })->first();

        $packageName = 'باقة التثمين الذكي';
        if ($evalType === 'expert') {
            $packageName = 'باقة التثمين المحكم';
        } elseif ($evalType === 'best') {
            $packageName = 'باقة التثمين الاحترافي';
        }

        $servicePrice = null;
        if ($rateTypeAnswer && $rateTypeAnswer->option && (float)$rateTypeAnswer->option->price > 0) {
            $servicePrice = (float) $rateTypeAnswer->option->price;
            $packageName = $rateTypeAnswer->option->option_ar ?? $rateTypeAnswer->option->option_en ?? $packageName;
        }

        $paymentAmount = $order->payments()->where('status', 'orderReceived')->value('amount');
        if ($paymentAmount && (float)$paymentAmount > 0) {
            $servicePrice = (float) $paymentAmount;
        }

        if (!$servicePrice) {
            if ($evalType === 'ai') $servicePrice = 15.0;
            elseif ($evalType === 'best') $servicePrice = 35.0;
            elseif ($evalType === 'expert') $servicePrice = 50.0;
            else $servicePrice = 15.0;
        }

        /* ===================== ITEM TITLE & TAGS ===================== */
        $brand = null;
        $model = null;
        $year = null;
        $tags = [];

        foreach ($order->details as $d) {
            $qText = $d->question?->question_ar ?? '';
            $val = $d->option?->option_ar ?? $d->value ?? '';
            if (!$val) continue;

            if (str_contains($qText, 'ماركة') || str_contains($qText, 'المصنعة')) {
                $brand = $val;
            }
            if (str_contains($qText, 'نوع') || str_contains($qText, 'فئة')) {
                $model = $val;
            }
            if (str_contains($qText, 'سنة الصنع')) {
                $year = $val;
            }
            if (mb_strlen($val) <= 25 && !str_contains($val, 'قيمة تجريبية') && $val !== 'No V' && (str_contains($qText, 'الحالة') || str_contains($qText, 'ضمان') || str_contains($qText, 'استهلاك') || str_contains($qText, 'وقود') || str_contains($qText, 'نظافة'))) {
                $tags[] = $val;
            }
        }

        $payload = is_array($order->payload) ? $order->payload : json_decode($order->payload, true);
        $itemTitle = $payload['order_name'] ?? null;
        if (!$itemTitle) {
            if ($brand && $model) {
                $itemTitle = "{$brand} – {$model}";
            } elseif ($brand) {
                $itemTitle = "{$category} – {$brand}";
            } else {
                $itemTitle = "طلب تثمين {$category}";
            }
        }

        $subDescParts = array_filter([$brand, $model, $year ? "موديل {$year}" : null]);
        $itemSubDescription = !empty($subDescParts) ? implode(' ، ', $subDescParts) : ($category ?? 'سلعة');
        $tags = array_slice(array_unique($tags), 0, 5);

        /* ===================== SPECS & CONDITION SECTIONS ===================== */
        $specsDetails = [];
        $conditionDetails = [];

        foreach ($details as $item) {
            $t = $item['title'];
            $v = $item['value'];
            if (str_contains($t, 'طريقة التقييم') || str_contains($t, 'حدد طريقة') || str_contains($t, 'rateTypeSelection')) {
                continue; // don't repeat the package question in specs
            }
            if ($v === 'No V' || str_contains($v, 'قيمة تجريبية') || empty(trim($v))) {
                continue;
            }
            if (str_contains($t, 'حالة') || str_contains($t, 'استهلاك') || str_contains($t, 'عيب') || str_contains($t, 'صيانة') || str_contains($t, 'نظافة') || str_contains($t, 'ضمان') || str_contains($t, 'بيع') || str_contains($t, 'مستبدلة') || str_contains($t, 'عطل')) {
                $conditionDetails[] = $item;
            } else {
                $specsDetails[] = $item;
            }
        }

        /* ===================== MAIN IMAGE ===================== */
        $image = null;
        $imageFile = $order->files->where('type', 'image')->first();
        if ($imageFile && $imageFile->file_path) {
            $filePath = ltrim(str_replace(['public/', 'storage/'], '', $imageFile->file_path), '/');
            $candidates = [
                public_path('storage/' . $filePath),
                storage_path('app/public/' . $filePath),
                public_path($imageFile->file_path),
                storage_path('app/' . $imageFile->file_path),
                base_path($imageFile->file_path),
            ];
            foreach ($candidates as $cand) {
                if (file_exists($cand) && is_file($cand)) {
                    $image = $cand;
                    break;
                }
            }
        }

        $pdf = \Mccarlosen\LaravelMpdf\Facades\LaravelMpdf::loadView('pdf.order-valuation-result', compact(
            'order',
            'category',
            'prices',
            'details',
            'reasoning',
            'image',
            'customerName',
            'servicePrice',
            'packageName',
            'itemTitle',
            'itemSubDescription',
            'tags',
            'specsDetails',
            'conditionDetails'
        ));

        return $pdf->stream('valuation-order-' . $order->id . '.pdf');
    }

    public function generateInvoicePdf(Request $request, $orderId)
    {
        $order = \App\Models\Order::with(['category', 'user', 'payments', 'details.question', 'details.option'])->findOrFail($orderId);

        $payload = is_array($order->payload) ? $order->payload : json_decode($order->payload, true);
        $orderName = $payload['order_name'] ?? ($order->category?->name_ar ?? 'N/A');

        $evalType = $order->evaluation_type;
        $rateTypeAnswer = $order->details()->whereHas('question', function ($q) {
            $q->where('type', 'rateTypeSelection');
        })->first();

        $packageName = 'باقة التثمين الذكي';
        if ($evalType === 'expert') {
            $packageName = 'باقة التثمين المحكم';
        } elseif ($evalType === 'best') {
            $packageName = 'باقة التثمين الاحترافي';
        }

        $servicePrice = null;
        if ($rateTypeAnswer && $rateTypeAnswer->option && (float)$rateTypeAnswer->option->price > 0) {
            $servicePrice = (float) $rateTypeAnswer->option->price;
            $packageName = $rateTypeAnswer->option->option_ar ?? $rateTypeAnswer->option->option_en ?? $packageName;
        }

        $paymentAmount = $order->payments()->where('status', 'orderReceived')->value('amount');
        if ($paymentAmount && (float)$paymentAmount > 0) {
            $servicePrice = (float) $paymentAmount;
        }

        if (!$servicePrice) {
            if ($evalType === 'ai') $servicePrice = 15.0;
            elseif ($evalType === 'best') $servicePrice = 35.0;
            elseif ($evalType === 'expert') $servicePrice = 50.0;
            else $servicePrice = 15.0;
        }

        $pdf = \Mccarlosen\LaravelMpdf\Facades\LaravelMpdf::loadView('pdf.invoice', compact('order', 'orderName', 'servicePrice', 'packageName'));

        return $pdf->download('invoice-' . $order->id . '.pdf');
    }



    public function reEvaluate(Request $request, $orderId = null)
    {
        // إذا تم إرسال مصفوفة المدخلات المعدلة (answers) مباشرة ضمن طلب الاحتجاج، نحولها لمسار تعديل المدخلات وإعادة التقييم بدون دفع
        if ($request->has('answers') && is_array($request->input('answers'))) {
            return $this->modifyInputsAndReEvaluate($request, $orderId);
        }

        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $orderId = $orderId ?? $request->input('order_id') ?? $request->input('orderId');

        if (!$orderId) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'رقم الطلب مطلوب' : 'Order ID is required.',
            ], 422);
        }

        $order = Order::with(['details.question', 'details.option', 'files', 'category', 'user', 'expert'])
            ->find($orderId);

        if (!$order) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'الطلب غير موجود' : 'Order not found.',
            ], 404);
        }

        // ─── التحقق من ملكية الطلب ───
        if (auth()->check() && !auth()->user()->hasAnyRole(['admin', 'superadmin']) && $order->user_id !== auth()->id()) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar'
                    ? 'غير مصرح لك بتقديم احتجاج على هذا الطلب'
                    : 'You are not authorized to object to this order.',
            ], 403);
        }

        // ─── تجهيز والتحقق من سبب الاحتجاج (يدعم الـ ID الرئيسي أو الـ Option ID الفرعي مثل 1001، 1002) ───
        $reasonText = $request->input('reason') ?? $request->input('objection_reason') ?? $request->input('notes');
        $reasonId = $request->input('reason_id') ?? $request->input('objection_reason_id') ?? $request->input('type_id');
        $optionId = $request->input('option_id') ?? $request->input('sub_reason_id') ?? $request->input('sub_option_id');

        $resolved = \App\Models\ObjectionReason::resolveSelection($reasonId, $optionId, $lang);
        $predefinedReason = $resolved['model'];
        $resolvedText = $resolved['text'];

        $finalReason = null;
        if (!empty($resolvedText) && !empty($reasonText)) {
            $finalReason = $resolvedText . ' - ' . $reasonText;
        } elseif (!empty($resolvedText)) {
            $finalReason = $resolvedText;
        } elseif (!empty($reasonText)) {
            $finalReason = $reasonText;
        }

        if (empty($finalReason)) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'يرجى كتابة أو اختيار سبب الاحتجاج' : 'Please provide or select an objection reason.',
            ], 422);
        }

        // ─── التحقق: إعادة التثمين مرة واحدة فقط ───
        if ($order->re_evaluation_count >= 1) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar'
                    ? 'لقد استنفذت فرصة الاحتجاج وإعادة التثمين المتاحة'
                    : 'You have already used your re-evaluation opportunity.',
            ], 400);
        }

        // ─── التحقق: خلال 24 ساعة من التقييم الأصلي ───
        if ($order->evaluated_at && $order->evaluated_at->diffInHours(now()) > 24) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar'
                    ? 'انتهت مهلة الاحتجاج وإعادة التثمين (24 ساعة)'
                    : 'Re-evaluation window has expired (24 hours).',
            ], 400);
        }

        // ─── التحقق: لازم يكون متقيم أصلاً ───
        if (!$order->evaluated_at) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar'
                    ? 'لا يمكن تقديم احتجاج لطلب لم يتم تقييمه بعد'
                    : 'Cannot re-evaluate an order that has not been evaluated yet.',
            ], 400);
        }

        return $this->executeReEvaluationFlow($order, $finalReason, $predefinedReason?->id, $lang);
    }

    /**
     * تعديل مدخلات الطلب وإعادة تقييمه فوراً بدون دفع (عند اختيار input_modification في الاحتجاج)
     * POST /valuation-orders/{orderId}/modify-inputs
     * POST /valuation-orders/{orderId}/input-modification
     * POST /orders/modify-inputs
     */
    public function modifyInputsAndReEvaluate(Request $request, $orderId = null)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $orderId = $orderId ?? $request->input('order_id') ?? $request->input('orderId');

        if (!$orderId) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'رقم الطلب مطلوب' : 'Order ID is required.',
            ], 422);
        }

        $order = Order::with(['details.question', 'details.option', 'files', 'category', 'user', 'expert'])
            ->find($orderId);

        if (!$order) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'الطلب غير موجود' : 'Order not found.',
            ], 404);
        }

        // ─── التحقق من ملكية الطلب ───
        if (auth()->check() && !auth()->user()->hasAnyRole(['admin', 'superadmin']) && $order->user_id !== auth()->id()) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar'
                    ? 'غير مصرح لك بتعديل هذا الطلب'
                    : 'You are not authorized to modify this order.',
            ], 403);
        }

        // ─── التحقق: إعادة التثمين مرة واحدة فقط ───
        if ($order->re_evaluation_count >= 1) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar'
                    ? 'لقد استنفذت فرصة الاحتجاج وتعديل المدخلات المتاحة'
                    : 'You have already used your re-evaluation opportunity.',
            ], 400);
        }

        // ─── التحقق: خلال 24 ساعة من التقييم الأصلي ───
        if ($order->evaluated_at && $order->evaluated_at->diffInHours(now()) > 24) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar'
                    ? 'انتهت مهلة الاحتجاج وتعديل المدخلات (24 ساعة)'
                    : 'Input modification & re-evaluation window has expired (24 hours).',
            ], 400);
        }

        // ─── التحقق: لازم يكون متقيم أصلاً ───
        if (!$order->evaluated_at) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar'
                    ? 'لا يمكن تقديم احتجاج أو تعديل مدخلات بدون دفع لطلب لم يتم تقييمه بعد'
                    : 'Cannot re-evaluate an order that has not been evaluated yet.',
            ], 400);
        }

        $request->validate([
            'answers' => 'required|array',
            'answers.*.question_id' => 'nullable|integer',
            'answers.*.option_id' => 'nullable',
            'answers.*.sub_option_id' => 'nullable',
            'answers.*.value' => 'nullable|string',
            'answers.*.price' => 'nullable|numeric',
            'answers.*.status' => 'nullable|integer',
            'answers.*.stageing' => 'nullable|integer',
            'oldImages' => 'nullable|array',
            'oldFiles' => 'nullable|array',
            'notes' => 'nullable|string|max:2000',
            'reason' => 'nullable|string|max:2000',
        ]);

        // ─── الاحتفاظ بباقة التقييم المدفوعة مسبقاً (rateTypeSelection) ───
        $originalRateTypeDetail = $order->details()
            ->whereHas('question', fn($q) => $q->where('type', 'rateTypeSelection'))
            ->first();

        $originalRateTypeData = $originalRateTypeDetail ? [
            'question_id' => $originalRateTypeDetail->question_id,
            'option_id' => $originalRateTypeDetail->option_id,
            'sub_option_id' => $originalRateTypeDetail->sub_option_id,
            'value' => $originalRateTypeDetail->value,
            'price' => $originalRateTypeDetail->price,
            'status' => $originalRateTypeDetail->status ?? 1,
            'stageing' => $originalRateTypeDetail->stageing,
        ] : null;

        // ─── تحديث الصور والملفات إذا تم إرسالها ───
        if ($request->has('oldImages')) {
            $oldImageIds = (array) $request->get('oldImages', []);
            $imagesToDelete = OrderFiles::where('order_id', $order->id)
                ->where('type', 'image')
                ->whereNotIn('id', $oldImageIds)
                ->get();
            foreach ($imagesToDelete as $file) {
                Storage::disk('public')->delete($file->file_path);
                $file->delete();
            }
        }

        if ($request->has('oldFiles')) {
            $oldFileIds = (array) $request->get('oldFiles', []);
            $filesToDelete = OrderFiles::where('order_id', $order->id)
                ->where('type', 'file')
                ->whereNotIn('id', $oldFileIds)
                ->get();
            foreach ($filesToDelete as $file) {
                Storage::disk('public')->delete($file->file_path);
                $file->delete();
            }
        }

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $file) {
                $path = $file->store('orders/' . $order->id . '/images', 'public');
                OrderFiles::create([
                    'order_id' => $order->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'type' => 'image',
                ]);
            }
        }

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                $path = $file->store('orders/' . $order->id . '/files', 'public');
                OrderFiles::create([
                    'order_id' => $order->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'type' => 'file',
                ]);
            }
        }

        $rateTypeAnswer = $order->details()
            ->whereHas('question', function ($q) {
                $q->where('type', 'rateTypeSelection');
            })
            ->first();

        $totalPrice = 0;
        $createImageAi = $request->has('create_image_ai')
            ? ($request->boolean('create_image_ai') || $request->input('create_image_ai') == 1)
            : (bool) $order->create_image_ai;

        if ($rateTypeAnswer && $rateTypeAnswer->option) {
            $totalPrice = (float) $rateTypeAnswer->option->price;
        }

        $hasNoImages = OrderFiles::where('order_id', $order->id)->where('type', 'image')->count() === 0;
        if ($createImageAi || $hasNoImages) {
            $totalPrice += (float) env('IMAGE_GENERATION_FEE', 5);
        }

        $order->update(['total_price' => $totalPrice]);

        // ─── استبدال الإجابات بالمدخلات المعدلة ───
        OrderDetails::where('order_id', $order->id)->delete();

        $allQuestionIds = [];
        $allOptionIds = [];
        foreach ($request->answers as $answer) {
            if (!empty($answer['question_id'])) {
                $allQuestionIds[] = (int) $answer['question_id'];
            }
            $opt = $answer['option_id'] ?? null;
            if (is_array($opt)) {
                $allOptionIds = array_merge($allOptionIds, $opt);
            } elseif ($opt !== null) {
                $allOptionIds[] = $opt;
            }
            $subOpt = $answer['sub_option_id'] ?? null;
            if ($subOpt !== null) {
                $allOptionIds[] = $subOpt;
            }
        }
        $validQuestionIds = \App\Models\Question::whereIn('id', array_unique($allQuestionIds))->pluck('id')->map(fn($id) => (int) $id)->toArray();
        $validOptionIds = \App\Models\QuestionOption::whereIn('id', $allOptionIds)->pluck('id')->toArray();

        $hasRateTypeInNewAnswers = false;
        foreach ($request->answers as $answer) {
            if (empty($answer['question_id']) || !in_array((int) $answer['question_id'], $validQuestionIds, true)) {
                \Illuminate\Support\Facades\Log::warning("OrderController::reEvaluate skipping non-existent question_id", ['order_id' => $order->id, 'question_id' => $answer['question_id'] ?? null]);
                continue;
            }
            if ($originalRateTypeData && (int) $answer['question_id'] === (int) $originalRateTypeData['question_id']) {
                $hasRateTypeInNewAnswers = true;
            }

            $optionIds = is_array($answer['option_id'] ?? null)
                ? $answer['option_id']
                : [$answer['option_id'] ?? null];

            if (empty(array_filter($optionIds))) {
                OrderDetails::create([
                    'order_id' => $order->id,
                    'question_id' => $answer['question_id'],
                    'option_id' => null,
                    'sub_option_id' => (isset($answer['sub_option_id']) && in_array($answer['sub_option_id'], $validOptionIds)) ? $answer['sub_option_id'] : null,
                    'value' => $answer['value'] ?? null,
                    'price' => $answer['price'] ?? null,
                    'status' => $answer['status'] ?? 1,
                    'stageing' => $answer['stageing'] ?? null,
                ]);
                continue;
            }

            foreach ($optionIds as $optionId) {
                if ($optionId === null || !in_array($optionId, $validOptionIds)) {
                    continue;
                }

                OrderDetails::create([
                    'order_id' => $order->id,
                    'question_id' => $answer['question_id'],
                    'option_id' => $optionId,
                    'sub_option_id' => (isset($answer['sub_option_id']) && in_array($answer['sub_option_id'], $validOptionIds)) ? $answer['sub_option_id'] : null,
                    'value' => $answer['value'] ?? null,
                    'price' => $answer['price'] ?? null,
                    'status' => $answer['status'] ?? 1,
                    'stageing' => $answer['stageing'] ?? null,
                ]);
            }
        }

        // إذا لم يرسل الموبايل سؤال الباقة ضمن المدخلات المعدلة، نعيد إرفاق الباقة المدفوعة تلقائياً
        if (!$hasRateTypeInNewAnswers && $originalRateTypeData) {
            OrderDetails::create(array_merge(['order_id' => $order->id], $originalRateTypeData));
        }

        $order->update([
            'payload' => json_encode($request->answers),
        ]);

        // ─── تحديد سبب الاحتجاج كـ "تعديل المدخلات" (input_modification) ───
        $inputModReason = \App\Models\ObjectionReason::where('type', 'input_modification')->first();
        $baseReasonTitle = $inputModReason
            ? $inputModReason->getTitle($lang)
            : ($lang === 'ar' ? 'تعديل المدخلات' : 'Input Modification');

        $extraNote = $request->input('notes') ?? $request->input('reason') ?? $request->input('objection_reason');
        $finalReason = !empty($extraNote) ? ($baseReasonTitle . ' - ' . $extraNote) : $baseReasonTitle;

        // إعادة تحميل العلاقات بعد تعديل المدخلات والصور
        $order->load(['details.question', 'details.option', 'files', 'category', 'user', 'expert']);

        return $this->executeReEvaluationFlow($order, $finalReason, $inputModReason?->id, $lang, true);
    }

    /**
     * تنفيذ مسار إعادة التثمين وإرسال الإشعارات (بدون دفع)
     */
    private function executeReEvaluationFlow(Order $order, string $finalReason, ?int $reasonModelId, string $lang, bool $isInputModified = false)
    {
        $originalExpertId = $order->expert_id;
        $originalExpert = $order->expert;
        $previousPrice = (float) ($order->total_price ?: ($order->ai_price ?: ($order->expert_price ?: 0)));

        $rateTypeAnswer = $order->details()
            ->whereHas('question', fn($q) => $q->where('type', 'rateTypeSelection'))
            ->first();

        $evaluationType = $rateTypeAnswer?->option?->badge ?? $rateTypeAnswer?->value ?? $order->evaluation_type;

        // ══════════════════════════════════════════════════════════════════════
        // 1. مسار باقة الذكاء الاصطناعي (AI): إعادة التسعير الفوري والإشعار
        // ══════════════════════════════════════════════════════════════════════
        if ($evaluationType === 'ai') {
            // حفظ سبب الاحتجاج والسعر السابق وزيادة عداد إعادة التقييم
            $order->update([
                'status' => 'beingReEstimated',
                'previous_price' => $previousPrice > 0 ? $previousPrice : $order->previous_price,
                'objection_reason' => $finalReason,
                'objection_reason_id' => $reasonModelId,
                'objected_at' => now(),
                'expert_evaluated' => 0,
                'ai_min_price' => null,
                'ai_max_price' => null,
                'ai_price' => null,
                'ai_confidence' => null,
                'ai_reasoning' => null,
            ]);
            $order->increment('re_evaluation_count');
            $order->refresh();
            $order->load(['details.question', 'details.option', 'files', 'category', 'user', 'expert']);

            // تشغيل الـ AI مع تمرير السعر السابق وسبب الاعتراض لإعادة التقييم الذكي المنصف
            app(\App\Services\ThamnEvaluationService::class)->runAiEvaluation($order, $previousPrice);
            $order->refresh();

            // إعادة توليد الصورة الافتراضية إذا كان الطلب يعتمد على صورة AI أو كان الاعتراض متعلقاً بالصورة
            $hasAiImage = $order->files->where('type', 'image')->filter(fn($f) => str_starts_with($f->file_name, 'ai_generated_'))->isNotEmpty();
            $hasNoUserImages = $order->files->where('type', 'image')->filter(fn($f) => !str_starts_with($f->file_name, 'ai_generated_'))->isEmpty();
            $reasonMentionsImage = str_contains(mb_strtolower($finalReason), 'صورة') || str_contains(mb_strtolower($finalReason), 'صوره') || str_contains(mb_strtolower($finalReason), 'image') || str_contains(mb_strtolower($finalReason), 'photo');

            if ($order->create_image_ai || $hasAiImage || $hasNoUserImages || $reasonMentionsImage) {
                $order->update(['create_image_ai' => true]);
                app(\App\Services\ThamnEvaluationService::class)->generateVirtualImageForOrder($order, null, true);
                $order->refresh();
            }

            $newPrice = $order->ai_price ?? $order->total_price;
            $newPriceFormatted = number_format((float) $newPrice, 0);
            $previousPriceFormatted = $previousPrice ? number_format((float) $previousPrice, 0) . ' ريال' : null;
            $customerFirstName = $order->user?->first_name ?: 'عميلنا العزيز';
            $customerFullName = $order->user ? ($order->user->first_name . ' ' . $order->user->last_name) : 'عميل ثمّن';

            // إرسال رسالة واتساب للعميل بالسعر الجديد وتوجيهه للدخول للتطبيق مباشرة
            if ($order->user && $order->user->phone) {
                try {
                    $customerWhatsappMsg = "يا هلا والله بك يا {$customerFirstName} .. تم الانتهاء من مراجعة وتعديل تقييم طلبك رقم {$order->id} بنجاح 🔄\n\n"
                        . "بناءً على " . ($isInputModified ? "تعديلك للمدخلات" : "اعتراضك على التقييم السابق") . "، قام نظام الذكاء الاصطناعي بتدقيق المعطيات وتحديث السعر العادل وفق أسعار السوق:\n"
                        . "💰 *السعر الجديد بعد المراجعة: {$newPriceFormatted} ريال*" . ($previousPriceFormatted ? " (السعر السابق: {$previousPriceFormatted})\n\n" : "\n\n")
                        . "📱 تفضل بالدخول على تطبيق ثمّن وشوف تفاصيل التقييم المحدث والتقرير كاملاً الآن.\n\n"
                        . "- فريق ثمّن";

                    app(\App\Services\WhatsAppService::class)->sendMessage($order->user->phone, $customerWhatsappMsg);
                } catch (\Exception $e) {
                    Log::error('Customer AI Objection WhatsApp Notification Failed: ' . $e->getMessage());
                }
            }

            // إرسال إيميل للعميل بالنتيجة والشهادة المحدثة
            if ($order->user && $order->user->email) {
                try {
                    \Illuminate\Support\Facades\Mail::to($order->user->email)->send(new \App\Mail\ValuationResultMail($order, 'ai'));
                } catch (\Throwable $e) {
                    Log::error('Customer AI Objection Email Notification Failed: ' . $e->getMessage());
                }
            }

            // إرسال FCM Notification لتطبيق الموبايل
            $tokens = $order->user?->getFcmTokens() ?? [];
            if (!empty($tokens)) {
                $isAr = ($order->user->preferred_language ?? 'ar') === 'ar';
                $this->notifyByFirebase(
                    $isAr ? 'تم تعديل السعر بناءً على طلبك 🎯' : 'Price adjusted based on your request',
                    $isAr
                        ? "قام الذكاء الاصطناعي بمراجعة طلبك وتعديل السعر للطلب رقم {$order->id} ليصبح {$newPriceFormatted} ريال. تفضل بالاطلاع على التفاصيل الآن."
                        : "AI reviewed your request and adjusted the price for order {$order->id} to {$newPriceFormatted} SAR. Check it now.",
                    $tokens,
                    ['data' => ['user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 'order_evaluated_ai']]
                );
            }

            // إرسال تنبيه لصاحب المشروع والإدارة عبر واتساب وإيميل
            try {
                $adminOrderLink = route('orders.show', $order->id);
                $ownerPhone = '966503955098';

                $adminWhatsAppMsg = "⚡ *تنبيه: تم تعديل السعر آلياً للطلب {$order->id} (باقة الذكاء الاصطناعي)*\n\n"
                    . "قام العميل *{$customerFullName}* بتقديم " . ($isInputModified ? "طلب تعديل مدخلات وإعادة تقييم" : "اعتراض") . "، وتولى الذكاء الاصطناعي مراجعة السلعة وتعديل التقييم فوراً 🔄\n\n"
                    . "📌 *سبب الاحتجاج:*\n{$finalReason}\n\n"
                    . "💰 *السعر السابق:* " . ($previousPrice ? number_format((float)$previousPrice, 0) . ' ريال' : 'غير محدد') . "\n"
                    . "✨ *السعر الجديد بعد التعديل:* {$newPriceFormatted} ريال\n\n"
                    . "تم إبلاغ العميل بالسعر الجديد وإرسال التقرير المحدث له بنجاح:";
                $adminWhatsAppMsg .= \App\Services\WhatsAppService::formatActionLink('عرض تفاصيل الطلب', $adminOrderLink, '🔍');

                app(\App\Services\WhatsAppService::class)->sendMessage($ownerPhone, $adminWhatsAppMsg);

                $adminEmails = \App\Models\User::role('superadmin')->pluck('email')->filter()->toArray();
                $defaultAdminEmail = config('mail.admin_email', 'thmmnapplic@gmail.com');
                if (!in_array($defaultAdminEmail, $adminEmails)) {
                    $adminEmails[] = $defaultAdminEmail;
                }
                foreach ($adminEmails as $aEmail) {
                    \Illuminate\Support\Facades\Mail::to($aEmail)->send(new \App\Mail\SystemNotificationMail(
                        "⚡ تعديل السعر آلياً للطلب {$order->id} بناءً على اعتراض العميل",
                        "حبير .. قام العميل {$customerFullName} بتقديم اعتراض على الطلب {$order->id}.\nسبب الاعتراض: {$finalReason}\nقام الذكاء الاصطناعي بإعادة التقييم وتعديل السعر إلى {$newPriceFormatted} ريال وإرسال النتيجة المحدثة للعميل فوراً.",
                        $adminOrderLink,
                        'عرض الطلب بالداشبورد'
                    ));
                }
            } catch (\Exception $e) {
                Log::error('Admin AI Objection Notification Failed: ' . $e->getMessage());
            }

            return response()->json([
                'status' => true,
                'message' => $lang === 'ar'
                    ? ($isInputModified ? 'تم تعديل المدخلات وإعادة تقييم الطلب بنجاح' : 'تمت إعادة تقييم الطلب وتعديل السعر بنجاح بناءً على اعتراضك')
                    : ($isInputModified ? 'Inputs modified and order re-evaluated successfully' : 'Order re-evaluated and price adjusted successfully based on objection'),
                'data' => [
                    'order_id' => $order->id,
                    'new_status' => $order->fresh()->status,
                    'new_price' => (float) $newPrice,
                    'ai_min_price' => (float) $order->ai_min_price,
                    'ai_max_price' => (float) $order->ai_max_price,
                    'objection_reason' => $order->objection_reason,
                    'objected_at' => $order->objected_at,
                ],
                'order_id' => $order->id,
                'new_status' => $order->fresh()->status,
                'new_price' => (float) $newPrice,
            ]);
        }

        // ══════════════════════════════════════════════════════════════════════
        // 2. مسار باقة الخبير (Expert) والتثمين الاحترافي الهجين (Best)
        // ══════════════════════════════════════════════════════════════════════
        $order->update([
            'status' => 'beingReEstimated',
            'previous_price' => $previousPrice > 0 ? $previousPrice : $order->previous_price,
            'objection_reason' => $finalReason,
            'objection_reason_id' => $reasonModelId,
            'objected_at' => now(),
            'ai_min_price' => null,
            'ai_max_price' => null,
            'ai_price' => null,
            'ai_confidence' => null,
            'ai_reasoning' => null,
            'expert_price' => null,
            'expert_reasoning' => null,
            'expert_evaluated' => 0,
            'thamn_price' => null,
            'thamn_by' => null,
            'thamn_at' => null,
        ]);

        $order->increment('re_evaluation_count');
        $order->refresh();
        $order->load(['details.question', 'details.option', 'files', 'category', 'user', 'expert']);

        if ($evaluationType === 'best') {
            // إعادة التقييم بواسطة الـ AI أولاً مع تضمين سبب الاعتراض والسعر السابق لتزويد الخبير بمقترح محدث
            app(\App\Services\ThamnEvaluationService::class)->runAiEvaluation($order, $previousPrice);
            if ($originalExpertId) {
                $order->update([
                    'expert_id' => $originalExpertId,
                    'status' => 'beingReEstimated',
                    'expert_evaluated' => 0,
                ]);
            } else {
                app(\App\Services\ThamnEvaluationService::class)->sendBestOrderToExperts($order);
            }
        } else {
            // باقة الخبير (expert)
            if ($originalExpertId) {
                $order->update([
                    'expert_id' => $originalExpertId,
                    'status' => 'beingReEstimated',
                    'expert_evaluated' => 0,
                ]);
            } else {
                $this->sendToExperts($order);
            }
        }

        // ─── إرسال إيميل وواتساب للخبير لتنبيهه بوجود احتجاج / تعديل مدخلات ───
        if ($originalExpert && $originalExpert->email) {
            try {
                $customerName = $order->user ? ($order->user->first_name . ' ' . $order->user->last_name) : 'العميل';
                $emailBody = "يا هلا بك يا خبيرنا الغالي! العميل {$customerName} طلب إعادة تقييم لمنتجه رقم {$order->id}" . ($isInputModified ? " بعد تعديل المدخلات.\n" : ".\n");
                if ($finalReason) {
                    $emailBody .= "سبب الاحتجاج: {$finalReason}\n";
                }
                $emailBody .= "يرجى الدخول وتدقيق السعر والتقييم مرة أخرى من خلال الرابط التالي.";

                \Illuminate\Support\Facades\Mail::to($originalExpert->email)->send(new \App\Mail\SystemNotificationMail(
                    'يا هلا بك.. طلب إعادة تقييم لمنتج (احتجاج)! 🔄',
                    $emailBody,
                    route('orders.show', $order->id),
                    'مراجعة الطلب الآن'
                ));
            } catch (\Exception $e) {
                Log::error('Re-evaluation Expert Notification Mail Failed: ' . $e->getMessage());
            }
        }

        if ($originalExpert && $originalExpert->phone) {
            try {
                $expertWhatsappMsg = "يا هلا بخبيرنا الغالي .. العميل قدم احتجاج وطلب إعادة تقييم لطلبه رقم {$order->id}" . ($isInputModified ? " (مع تعديل المدخلات)" : "") . " 🔄\n";
                if ($finalReason) {
                    $expertWhatsappMsg .= "سبب الاحتجاج: {$finalReason}\n";
                }
                $expertWhatsappMsg .= "تكفى ادخل ودقق السعر والتقييم مرة ثانية.";
                $expertLink = route('orders.show', $order->id);
                $expertWhatsappMsg .= \App\Services\WhatsAppService::formatActionLink('مراجعة الطلب الآن', $expertLink, '🔍');

                app(\App\Services\WhatsAppService::class)->sendMessage($originalExpert->phone, $expertWhatsappMsg);
            } catch (\Exception $e) {
                Log::error('Expert Objection WhatsApp Notification Failed: ' . $e->getMessage());
            }
        }

        // ─── إرسال رسالة واتساب للعميل لتأكيد استلام الاحتجاج ───
        if ($order->user && $order->user->phone) {
            try {
                $customerFirstName = $order->user->first_name ?: 'عميلنا العزيز';
                $customerWhatsappMsg = "يا هلا والله بك يا {$customerFirstName} .. استلمنا " . ($isInputModified ? "تعديلاتك وطلب إعادة التقييم" : "احتجاجك على تقييم") . " طلبك رقم {$order->id} بنجاح 🔄\n\n"
                    . "ولا تشيل هم .. فريقنا والخبير المختص بيراجعون السعر وتفاصيل السلعة بدقة، ونبشرك بالنتيجة بأقرب وقت بإذن الله 🤝\n\n"
                    . "📱 تقدر تتابع حالة طلبك وتفاصيل التقييم أولاً بأول من داخل تطبيق ثمّن.\n\n"
                    . "- فريق ثمّن";

                app(\App\Services\WhatsAppService::class)->sendMessage($order->user->phone, $customerWhatsappMsg);
            } catch (\Exception $e) {
                Log::error('Customer Objection WhatsApp Notification Failed: ' . $e->getMessage());
            }
        }

        // ─── إرسال إيميل للعميل لتأكيد استلام الاحتجاج ───
        if ($order->user && $order->user->email) {
            try {
                $customerFirstName = $order->user->first_name ?: 'عميلنا العزيز';
                $emailSubject = "تم استلام طلب الاحتجاج وإعادة التقييم لطلبك {$order->id} 🔄";
                $emailContent = "يا هلا بك يا {$customerFirstName}،\n\n"
                    . "تم استلام احتجاجك وطلب إعادة التقييم لطلبك رقم {$order->id} بنجاح.\n\n"
                    . "سبب الاحتجاج المسجل:\n{$finalReason}\n\n"
                    . "طلبك الآن قيد التدقيق والمراجعة بعناية من قبل فريق الإدارة والخبير المختص لضمان دقة التثمين، وسيتم إشعارك فور اكتمال التقييم.\n\n"
                    . "شاكرين ومقدرين ثقتك بنا.";

                \Illuminate\Support\Facades\Mail::to($order->user->email)->send(new \App\Mail\SystemNotificationMail(
                    $emailSubject,
                    $emailContent,
                    route('orders.show', $order->id),
                    'عرض تفاصيل الطلب'
                ));
            } catch (\Exception $e) {
                Log::error('Customer Objection Email Notification Failed: ' . $e->getMessage());
            }
        }

        // ─── إرسال واتساب وإيميل لصاحب المشروع والإدارة فور ورود الاحتجاج ───
        // try {
        //     $customerFullName = $order->user ? ($order->user->first_name . ' ' . $order->user->last_name) : 'عميل ثمن';
        //     $customerPhone = $order->user?->phone ?: 'غير متوفر';
        //     $categoryName = $order->category?->name_ar ?: 'غير محدد';
        //     $adminOrderLink = route('orders.show', $order->id);

        //     $ownerPhone = '966503955098';
        //     $adminWhatsAppMsg = "⚠️ *تنبيه: احتجاج جديد على التقييم في منصة ثمن*\n\n"
        //         . "مشرفنا الغالي .. العميل *{$customerFullName}* قدّم احتجاجاً وطلب إعادة تقييم لطلبه رقم *{$order->id}* 🔄\n\n"
        //         . "📌 *سبب الاحتجاج:*\n{$finalReason}\n\n"
        //         . "📁 *القسم:* {$categoryName}\n"
        //         . "👤 *جوال العميل:* {$customerPhone}\n\n"
        //         . "تفضل بالدخول للوحة التحكم لمراجعة تفاصيل الاحتجاج والرد على العميل مباشرة:";

        //     $adminWhatsAppMsg .= \App\Services\WhatsAppService::formatActionLink('عرض الاحتجاج والرد عليه', $adminOrderLink, '⚖️');

        //     app(\App\Services\WhatsAppService::class)->sendMessage($ownerPhone, $adminWhatsAppMsg);

        //     $adminEmails = \App\Models\User::role('superadmin')->pluck('email')->filter()->toArray();
        //     $defaultAdminEmail = config('mail.admin_email', 'thmmnapplic@gmail.com');
        //     if (!in_array($defaultAdminEmail, $adminEmails)) {
        //         $adminEmails[] = $defaultAdminEmail;
        //     }

        //     $adminEmailSubject = "⚠️ تنبيه عاجل: احتجاج جديد على التقييم للطلب {$order->id} من العميل {$customerFullName}";
        //     $adminEmailContent = "مشرفنا الغالي،\n\n"
        //         . "تم تقديم احتجاج رسمي وطلب إعادة تثمين لطلب في المنصة بالبيانات التالية:\n\n"
        //         . "• رقم الطلب: {$order->id}\n"
        //         . "• اسم العميل: {$customerFullName}\n"
        //         . "• جوال العميل: {$customerPhone}\n"
        //         . "• قسم السلعة: {$categoryName}\n"
        //         . "• تاريخ الاحتجاج: " . now()->format('Y-m-d H:i') . "\n\n"
        //         . "📌 سبب الاحتجاج المرفوع من العميل:\n"
        //         . "{$finalReason}\n\n"
        //         . "يرجى الدخول إلى لوحة التحكم لمراجعة تفاصيل الاحتجاج والرد على العميل برسالة واتساب منظمة عبر النظام.";

        //     foreach ($adminEmails as $aEmail) {
        //         \Illuminate\Support\Facades\Mail::to($aEmail)->send(new \App\Mail\SystemNotificationMail(
        //             $adminEmailSubject,
        //             $adminEmailContent,
        //             $adminOrderLink,
        //             'عرض الاحتجاج والرد عليه'
        //         ));
        //     }
        // } catch (\Exception $e) {
        //     Log::error('Admin Objection Notification (WhatsApp/Email) Failed: ' . $e->getMessage());
        // }

        // FCM Notification لإعادة التقييم (Saudi Phrasing)
        $tokens = $order->user?->getFcmTokens() ?? [];
        if (!empty($tokens)) {
            $isAr = ($order->user->preferred_language ?? 'ar') === 'ar';
            $this->notifyByFirebase(
                $isAr ? 'ولايهمك .. تم استلام طلب الاحتجاج وإعادة التقييم' : 'Objection & re-evaluation request received',
                $isAr
                ? "استلمنا طلب إعادة التقييم لمنتجك رقم {$order->id} وبدأنا مرحلة المراجعة فوراً"
                : "We received your objection & re-evaluation request for product {$order->id} and started the review process immediately.",
                $tokens,
                ['data' => ['user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 're_evaluation_requested']]
            );
        }

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar'
                ? ($isInputModified ? 'تم تعديل المدخلات وطلب إعادة التقييم بنجاح بدون رسوم إضافية' : 'تم تقديم الاحتجاج وطلب إعادة التقييم بنجاح')
                : ($isInputModified ? 'Inputs modified and re-evaluation requested successfully without extra fees' : 'Objection and re-evaluation requested successfully'),
            'data' => [
                'order_id' => $order->id,
                'new_status' => $order->fresh()->status,
                'objection_reason' => $order->fresh()->objection_reason,
                'objected_at' => $order->fresh()->objected_at,
            ],
            'order_id' => $order->id,
            'new_status' => $order->fresh()->status,
        ]);
    }

    /**
     * Dedicated objection endpoint alias for clarity
     * POST /valuation-orders/{orderId}/objection
     * POST /valuation-orders/objection
     * POST /orders/objection
     */
    public function submitObjection(Request $request, $orderId = null)
    {
        return $this->reEvaluate($request, $orderId);
    }

    /**
     * @deprecated Use ThamnEvaluationService::runAiEvaluation() instead — it correctly attaches images.
     */
    private function runAiEvaluation(Order $order): void
    {
        // Delegate to the service that properly handles image attachments
        app(\App\Services\ThamnEvaluationService::class)->runAiEvaluation($order);
    }

    // ===============================
// إرسال للأخصائيين للتقييم
// ===============================
    private function sendToExperts(Order $order): void
    {
        // نغير حالة الأوردر
        $order->update([
            'status' => 'waiting_expert',
            'expert_evaluated' => 0, // لم يتم تقييمه بعد
        ]);

        $expertQuery = \App\Models\User::role('expert');
        if ($order->category_id) {
            $expertQuery->where('category_id', $order->category_id);
        }
        $expert = $expertQuery->first();
        if ($expert) {
            $order->update([
                'expert_id' => $expert->id,
                'status' => 'beingEstimated',

            ]);

            // إرسال Notification للخبير
            $expert->notify(new \App\Notifications\OrderAssignedToExpert($order));
        }

        // إرسال Notification للمستخدم
        $order->user->notify(new \App\Notifications\OrderSentForExpertEvaluation($order));

        // FCM Notification للمستخدم
        $tokens = $order->user->getFcmTokens();
        if (!empty($tokens)) {
            $this->notifyByFirebase(
                lang('جارِ تقييم منتجك 🔍', 'Your product is being evaluated 🔍', request()),
                lang("لقد استلم خبيرنا طلبك رقم {$order->id}، وسيتم إخطارك بالنتيجة فور الانتهاء.", "Our expert has received your order {$order->id} and will notify you with the result shortly.", request()),
                $tokens,
                ['data' => ['user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 'sent_to_expert']]
            );
        }

        Log::info("Order sent to expert", [
            'order_id' => $order->id,
            'expert_id' => $order->expert_id ?? null
        ]);
    }

    // ===============================
// تثمين ثمن المنتج
// ===============================
    private function runPricingEvaluation(Order $order): void
    {
        // مثال: حساب متوسط بين AI و Expert إذا متوفرين
        $aiPrice = $order->ai_price ?? null;
        $expertPrice = $order->expert_price ?? null;

        $thamnPrice = null;

        if ($aiPrice && $expertPrice) {
            $thamnPrice = round(($aiPrice + $expertPrice) / 2, 2);
        } elseif ($aiPrice) {
            $thamnPrice = $aiPrice;
        } elseif ($expertPrice) {
            $thamnPrice = $expertPrice;
        }

        $order->update([
            'thamn_price' => $thamnPrice,
            'thamn_by' => auth()->id() ?? null,
            'thamn_at' => now(),
            'status' => 'beingEstimated',

        ]);

        // إرسال Notification للمستخدم
        $order->user->notify(new \App\Notifications\OrderThamnPriceCalculated($order));

        Log::info("Thamn price calculated", [
            'order_id' => $order->id,
            'thamn_price' => $thamnPrice
        ]);
    }

    public function resendOrder(Request $request, $orderId)
    {
        $rawLang = strtolower($request->query('lang') ?? $request->header('Accept-Language', 'ar'));
        $lang = str_starts_with($rawLang, 'en') ? 'en' : 'ar';

        $order = Order::findOrFail($orderId);

        // 1. قراءة خيار توليد الصورة بالذكاء الاصطناعي من الطلب وحساب الصور الحقيقية المرفوعة
        $hasNoImages = $order->files->where('type', 'image')->filter(fn($f) => !str_starts_with($f->file_name, 'ai_generated_'))->count() === 0;
        $createImageAi = $request->has('create_image_ai')
            ? ($request->boolean('create_image_ai') || $request->input('create_image_ai') == 1 || $request->input('create_image_ai') === 'true')
            : (bool) ($order->create_image_ai || $hasNoImages);

        if ($hasNoImages) {
            $createImageAi = true;
        }

        // إذا كان الطلب يعتمد على صورة AI، نحذف الصورة السابقة ليتولى النظام توليد صورة محدثة ومطابقة بعد الدفع
        if ($createImageAi) {
            $oldAiFiles = $order->files()->where('type', 'image')->where('file_name', 'like', 'ai_generated_%')->get();
            foreach ($oldAiFiles as $oldFile) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($oldFile->file_path);
                $oldFile->delete();
            }
        }

        // 2. تحديد نوع التقييم (AI أو Expert أو Best)
        $rateTypeAnswer = $order->details()
            ->whereHas('question', function ($q) {
                $q->where('type', 'rateTypeSelection');
            })
            ->first();

        $evaluationType = $rateTypeAnswer?->option?->badge
            ?? $rateTypeAnswer?->value
            ?? $order->evaluation_type;

        // 3. تصفير نتائج التثمين السابقة وحفظ خيار create_image_ai وتعيين الحالة إلى notPaid
        // تنبيه مهم: لا يتم وضع الطلب beingEstimated ولا تشغيل الذكاء الاصطناعي ولا إشعار الخبراء هنا
        // لأن العميل لم يدفع بعد! يتم التوجيه والتقييم تلقائياً عبر PaymentController فقط بعد تأكيد الدفع
        $order->update([
            'status'           => 'notPaid',
            'create_image_ai'  => $createImageAi,
            'expert_evaluated' => 0,
            'expert_id'        => null,
            'expert_price'     => null,
            'expert_min_price' => null,
            'expert_max_price' => null,
            'expert_reasoning' => null,
            'ai_price'         => null,
            'ai_min_price'     => null,
            'ai_max_price'     => null,
            'ai_confidence'    => null,
            'ai_reasoning'     => null,
            'thamn_price'      => null,
            'thamn_by'         => null,
            'thamn_at'         => null,
            'evaluated_at'     => null,
        ]);

        // 4. إعادة حساب وتحديث سعر الباقة (مع رسوم توليد الصورة 5 ريال إذا اختارها العميل أو مفيش صور)
        $totalPrice = 0;
        $totalPrice = 0;
        $createImageAi = $request->has('create_image_ai')
            ? ($request->boolean('create_image_ai') || $request->input('create_image_ai') == 1)
            : (bool) $order->create_image_ai;

        if ($rateTypeAnswer && $rateTypeAnswer->option) {
            $totalPrice = (float) $rateTypeAnswer->option->price;
        } elseif ($order->total_price > 0) {
            $totalPrice = (float) $order->total_price;
        }
        if ($createImageAi || $hasNoImages) {
            $totalPrice += (float) env('IMAGE_GENERATION_FEE', 5);
        }
        if ($totalPrice > 0) {
            $order->update(['total_price' => $totalPrice]);
        }

        // 5. إشعار العميل بأن الطلب تم تجهيزه للدفع
        try {
            $order->user->notify(new \App\Notifications\OrderResent($order));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Resend order notification failed: ' . $e->getMessage());
        }

        $order->refresh();

        return response()->json([
            'status'          => true,
            'message'         => $lang === 'ar' ? 'تم تجهيز الطلب لإعادة التثمين، بانتظار إتمام الدفع' : 'Order prepared for re-evaluation, awaiting payment',
            'order_id'        => $order->id,
            'order_status'    => 'notPaid',
            'new_status'      => 'notPaid',
            'create_image_ai' => (bool) $createImageAi,
            'order'           => [
                'id'              => $order->id,
                'status'          => 'notPaid',
                'evaluation_type' => $evaluationType,
                'total_price'     => $order->total_price,
                'create_image_ai' => (bool) $createImageAi,
            ],
        ]);
    }
    public function sendToMarket(Request $request, $orderId)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $order = Order::findOrFail($orderId);

        $request->validate([
            'send' => 'required|boolean', // true => نرسل للسوق، false => لا
        ]);

        // ─── يجب أن يكون المنتج متقيم قبل إرساله للسوق ───
        $isEvaluated = $order->thamn_price || $order->ai_price || $order->expert_price;

        if (!$isEvaluated) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar'
                    ? 'يجب تقييم المنتج قبل إرساله للسوق'
                    : 'Product must be evaluated before sending to market.',
            ], 400);
        }

        if (!$order->total_price) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar'
                    ? 'يجب حساب سعر المنتج قبل إرساله للسوق'
                    : 'Product price must be calculated before sending to market.',
            ], 400);
        }

        if ($request->send) {
            // تحديث الحالة للسوق
            $order->update([
                'status' => 'sent_to_market'
            ]);

            // Notification للمستخدم أن المنتج أرسل للسوق
            $order->user->notify(new \App\Notifications\OrderSentToMarket($order));

            // FCM Notification
            $tokens = $order->user->getFcmTokens();
            if (!empty($tokens)) {
                $isAr = ($order->user->preferred_language ?? 'ar') === 'ar';
                $this->notifyByFirebase(
                    $isAr ? 'منتجك في السوق الآن' : 'Your product is in the market now',
                    $isAr
                    ? "تم إدراج منتجك رقم {$order->id} في سوق ثمن بنجاح يمكن للمشترين رؤيته الآن"
                    : "Your product {$order->id} has been successfully listed in Thamn market. Buyers can now see it.",
                    $tokens,
                    ['data' => ['user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 'sent_to_market']]
                );
            }

            return response()->json([
                'status' => true,
                'message' => $lang === 'ar'
                    ? 'تم إرسال الطلب للسوق بنجاح'
                    : 'Order sent to market successfully',
                'order_id' => $order->id,
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar'
                ? 'لم يتم إرسال الطلب للسوق'
                : 'Order not sent to market',
            'order_id' => $order->id,
        ]);
    }


}
