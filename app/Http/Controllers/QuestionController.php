<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Question;
use Illuminate\Http\Request;
use App\Models\QuestionOption;
use App\Models\QuestionStep;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class QuestionController extends Controller
{
    public function index(Request $request)
    {
        $categories = Category::with(['questions' => function ($query) use ($request) {
            if ($request->filled('flow')) {
                if ($request->flow === 'valuation') {
                    $query->whereIn('flow', ['valuation', 'both']);
                } elseif ($request->flow === 'market') {
                    $query->whereIn('flow', ['market', 'both']);
                }
            }
            // Order questions by order ASC, then by created_at ASC
            $query->orderBy('order', 'asc')->orderBy('created_at', 'asc');
        }])->withCount('questions')->orderBy('created_at', 'asc')->get();

        $uncategorizedQuestions = Question::whereNull('category_id')->where(function($query) use ($request) {
            if ($request->filled('flow')) {
                if ($request->flow === 'valuation') {
                    $query->whereIn('flow', ['valuation', 'both']);
                } elseif ($request->flow === 'market') {
                    $query->whereIn('flow', ['market', 'both']);
                }
            }
        })->orderBy('order', 'asc')->orderBy('created_at', 'asc')->get();

        $steps = \App\Models\QuestionStep::orderBy('sort_order', 'asc')->get();

        return view('questions.index', [
            'categories' => $categories,
            'uncategorizedQuestions' => $uncategorizedQuestions,
            'steps' => $steps,
            'flow'      => $request->flow
        ]);
    }


    public function create(Request $request)
    {
        $categories = Category::where('is_active', 1)->withCount('questions')->get();

        $steps = QuestionStep::where('is_active', 1)
            ->orderBy('sort_order')
            ->get();

        return view('questions.create', compact('categories','steps'))
            ->with('flow', $request->flow);
    }

    public function store(Request $request)
    {
        $request->validate([
            'category_id' => 'required|exists:categories,id',
            'question_ar' => 'required|string|max:255',
            'question_en' => 'nullable|string|max:255',
            'type' => 'required',
            'order' => 'nullable|integer',
            'options_ar' => 'nullable|array',
            'options_en' => 'nullable|array',
            'options_image.*' => 'nullable|image|max:2048',
            'options_min.*' => 'nullable|numeric',
            'options_max.*' => 'nullable|numeric',
            'sub_options_ar' => 'nullable|array',
            'sub_options_en' => 'nullable|array',
            'sub_options_min' => 'nullable|array',
            'sub_options_max' => 'nullable|array',
            'flow' => 'required|in:valuation,market,both',

        ]);

        $data = $request->only([
            'category_id',
            'question_ar',
            'question_en',
            'description_ar',
            'description_en',
            'type',
            'order',
            'min_value',
            'max_value',
            'step',
            'stageing',
            'flow',
            'settings'
        ]);
        $data['group_type'] = $request->group_type;
        $data['is_required'] = $request->has('is_required');
        $data['is_active']   = $request->is_active ?? 1;

        $question = Question::create($data);

    //     $optionTypes = [
    // 'singleChoiceCard','singleChoiceChip',
    // 'singleChoiceChipWithImage','rateTypeSelection','productAges','singleChoiceDropdown','valueRangeSlider','singleSelectionSlider','multiSelection','progress'
    //     ];


            foreach ($request->options_ar ?? [] as $index => $option_ar) {

                $imagePath = null;
                if (isset($request->options_image[$index])) {
                    $imagePath = $request->options_image[$index]->store('options', 'public');
                }

                $option = QuestionOption::create([
                    'question_id'   => $question->id,
                    'option_ar'     => $option_ar,
                    'option_en'     => $request->options_en[$index] ?? null,
                    'description_ar'=> $request->options_description_ar[$index] ?? null,
                    'description_en'=> $request->options_description_en[$index] ?? null,
                    'image'         => $imagePath,
                    'order'         => $request->options_order[$index] ?? $index,
                    'min'           => $request->options_min[$index] ?? null,
                    'max'           => $request->options_max[$index] ?? null,
                    'price'         => $request->options_price[$index] ?? null,
                    'badge'         => $request->options_badge[$index] ?? null,
                    'sub_options_title' => $request->options_subOptionsTitle[$index] ?? null,
                    'is_active'     => true,
                    'status'        => isset($request->options_status[$index]) ? filter_var($request->options_status[$index], FILTER_VALIDATE_BOOLEAN) : true,
                ]);

                // التعامل مع الـ sub-options
                if(isset($request->sub_options_ar[$index]) && is_array($request->sub_options_ar[$index])) {
                    foreach ($request->sub_options_ar[$index] as $subIndex => $sub_ar) {
                        QuestionOption::create([
                            'question_id'      => $question->id,
                            'parent_option_id' => $option->id,
                            'option_ar'        => $sub_ar,
                            'option_en'        => $request->sub_options_en[$index][$subIndex] ?? null,
                            'description_ar'   => $request->sub_options_description_ar[$index][$subIndex] ?? null,
                            'description_en'   => $request->sub_options_description_en[$index][$subIndex] ?? null,
                            'order'            => $subIndex,
                            'min'              => $request->sub_options_min[$index][$subIndex] ?? null,
                            'max'              => $request->sub_options_max[$index][$subIndex] ?? null,
                            'image'            => isset($request->sub_options_image[$index][$subIndex]) ? $request->sub_options_image[$index][$subIndex]->store('options', 'public') : null,
                            'is_active'        => true,
                            'status'           => isset($request->sub_options_status[$index][$subIndex]) ? filter_var($request->sub_options_status[$index][$subIndex], FILTER_VALIDATE_BOOLEAN) : true,
                        ]);
                    }
                }
            }


        return redirect()->route('questions.index')
            ->with('success', 'تمت إضافة السؤال والخيارات بنجاح');
    }
    public function show(Question $question)
    {

        $question->load('category', 'options'); // جلب الفئة والخيارات
        return view('questions.show', compact('question'));
    }

    public function edit(Request $request, Question $question)
    {
        $steps = QuestionStep::where('is_active', 1)
            ->orderBy('sort_order')
            ->get();

        $categories = Category::where('is_active', 1)->get();

        return view('questions.edit', compact('question','categories','steps'))
            ->with('flow', $request->flow);
    }

    public function update(Request $request, Question $question)
    {
        $request->validate([
            'category_id' => 'required|exists:categories,id',
            'question_ar' => 'required|string|max:255',
            'question_en' => 'nullable|string|max:255',
            'description_ar' => 'nullable|string',
            'description_en' => 'nullable|string',

            'type' => 'required',

            'order' => 'nullable|integer',
            'flow' => 'required|in:valuation,market,both',

            'options_ar' => 'nullable|array',
            'options_en' => 'nullable|array',
            'options_image.*' => 'nullable|image|max:2048',
            'options_min.*' => 'nullable|numeric',
            'options_max.*' => 'nullable|numeric',

            'sub_options_ar' => 'nullable|array',
            'sub_options_en' => 'nullable|array',
            'sub_options_min' => 'nullable|array',
            'sub_options_max' => 'nullable|array',
        ]);

        // ===================== تحديث السؤال =====================
        $data = $request->only([
            'category_id',
            'question_ar',
            'question_en',
            'description_ar',
            'description_en',
            'type',
            'order',
            'min_value',
            'max_value',
            'step',
            'stageing',
            'settings',
            'flow',
            'group_type'
        ]);

        $data['group_type'] = $request->group_type;

        $data['is_required'] = $request->has('is_required');
        $data['is_active']   = $request->is_active ?? 1;

        $question->update($data);

        // Get the IDs of options and sub-options that are kept
        $keptOptionIds = $request->options_id ?? [];
        $keptSubOptionIds = [];
        if ($request->sub_options_id) {
            foreach ($request->sub_options_id as $subIds) {
                if (is_array($subIds)) {
                    $keptSubOptionIds = array_merge($keptSubOptionIds, $subIds);
                }
            }
        }
        $keptSubOptionIds = array_filter($keptSubOptionIds);

        // Delete options that are not in the kept lists
        $parentOptionsToDelete = QuestionOption::where('question_id', $question->id)
            ->whereNull('parent_option_id')
            ->whereNotIn('id', $keptOptionIds)
            ->get();
        foreach ($parentOptionsToDelete as $opt) {
            try {
                $opt->delete();
            } catch (\Illuminate\Database\QueryException $e) {
                if ($e->getCode() == '23000') {
                    $opt->update(['is_active' => false]);
                }
            }
        }

        $subOptionsToDelete = QuestionOption::where('question_id', $question->id)
            ->whereNotNull('parent_option_id')
            ->whereNotIn('id', $keptSubOptionIds)
            ->get();
        foreach ($subOptionsToDelete as $opt) {
            try {
                $opt->delete();
            } catch (\Illuminate\Database\QueryException $e) {
                if ($e->getCode() == '23000') {
                    $opt->update(['is_active' => false]);
                }
            }
        }

        foreach ($request->options_ar ?? [] as $index => $option_ar) {
            $optionId = $request->options_id[$index] ?? null;
            $imagePath = null;
            
            if (isset($request->options_image[$index])) {
                $imagePath = $request->options_image[$index]->store('options', 'public');
            }

            $optionData = [
                'question_id'   => $question->id,
                'parent_option_id'=> null,
                'option_ar'     => $option_ar,
                'option_en'     => $request->options_en[$index] ?? null,
                'description_ar'=> $request->options_description_ar[$index] ?? null,
                'description_en'=> $request->options_description_en[$index] ?? null,
                'order'         => $request->options_order[$index] ?? $index,
                'min'           => $request->options_min[$index] ?? null,
                'max'           => $request->options_max[$index] ?? null,
                'price'         => $request->options_price[$index] ?? null,
                'badge'         => $request->options_badge[$index] ?? null,
                'sub_options_title' => $request->options_subOptionsTitle[$index] ?? null,
                'is_active'     => true,
                'status'        => isset($request->options_status[$index]) ? filter_var($request->options_status[$index], FILTER_VALIDATE_BOOLEAN) : true,
            ];

            if ($imagePath) {
                $optionData['image'] = $imagePath;
            }

            if ($optionId) {
                $option = QuestionOption::find($optionId);
                if ($option) {
                    $option->update($optionData);
                } else {
                    $option = QuestionOption::create($optionData);
                }
            } else {
                $option = QuestionOption::create($optionData);
            }

            // -------- sub options --------
            if (!empty($request->sub_options_ar[$index])) {
                foreach ($request->sub_options_ar[$index] as $subIndex => $sub_ar) {
                    $subOptionId = $request->sub_options_id[$index][$subIndex] ?? null;
                    
                    $subData = [
                        'question_id'      => $question->id,
                        'parent_option_id' => $option->id,
                        'option_ar'        => $sub_ar,
                        'option_en'        => $request->sub_options_en[$index][$subIndex] ?? null,
                        'description_ar'   => $request->sub_options_description_ar[$index][$subIndex] ?? null,
                        'description_en'   => $request->sub_options_description_en[$index][$subIndex] ?? null,
                        'order'            => $subIndex,
                        'min'              => $request->sub_options_min[$index][$subIndex] ?? null,
                        'max'              => $request->sub_options_max[$index][$subIndex] ?? null,
                        'price'            => $request->options_price[$index] ?? null,
                        'badge'            => $request->options_badge[$index] ?? null,
                        'sub_options_title' => $request->options_subOptionsTitle[$index] ?? null,
                        'is_active'        => true,
                        'status'           => isset($request->sub_options_status[$index][$subIndex]) ? filter_var($request->sub_options_status[$index][$subIndex], FILTER_VALIDATE_BOOLEAN) : true,
                    ];

                      if ($request->hasFile("sub_options_image.{$index}.{$subIndex}")) {
                          $subData['image'] = $request->file("sub_options_image.{$index}.{$subIndex}")->store('options', 'public');
                      }

                    if ($subOptionId) {
                        $subOption = QuestionOption::find($subOptionId);
                        if ($subOption) {
                            $subOption->update($subData);
                        } else {
                            QuestionOption::create($subData);
                        }
                    } else {
                        QuestionOption::create($subData);
                    }
                }
            }
        }


        return redirect()->route('questions.index')
            ->with('success', 'تم تحديث السؤال والخيارات بنجاح');
    }

    public function reorder(Request $request)
    {
        $request->validate([
            'order' => 'required|array',
            'order.*.id' => 'required|exists:questions,id',
            'order.*.position' => 'required|integer',
        ]);

        foreach ($request->order as $item) {
            Question::where('id', $item['id'])->update(['order' => $item['position']]);
        }

        return response()->json(['success' => true, 'message' => 'تم تحديث الترتيب بنجاح']);
    }

    public function toggleActive(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:questions,id',
            'is_active' => 'required|boolean',
        ]);

        $question = Question::findOrFail($request->id);
        $question->is_active = $request->is_active;
        $question->save();

        return response()->json(['success' => true, 'message' => 'تم تحديث حالة السؤال بنجاح']);
    }

    public function destroy(Question $question)
    {
        $question->delete();
        return redirect()->route('questions.index')->with('success', 'تم حذف السؤال بنجاح');
    }

    /**
     * رفع/تغيير صورة خيار واحد (يُستخدم من شبكة الأيقونات في صفحة تعديل السؤال).
     */
    public function updateOptionImage(Request $request, QuestionOption $option)
    {
        $request->validate([
            'image' => 'required|image|max:2048',
        ]);

        if ($option->image) {
            Storage::disk('public')->delete($option->image);
        }

        $option->update([
            'image' => $request->file('image')->store('options', 'public'),
        ]);

        return response()->json([
            'success' => true,
            'url'     => asset('storage/' . $option->image),
        ]);
    }

    /**
     * رفع صور كثيرة مرة واحدة وربط كل صورة بالخيار الخاص بها حسب اسم الملف:
     *  - مفتاح الأيقونة (badge) مثل: check_engine.png
     *  - أو الاسم الإنجليزي للخيار مثل: Check Engine.png
     *  - أو رقم ترتيب الخيار مثل: 1.png
     */
    public function bulkOptionImages(Request $request, Question $question)
    {
        $request->validate([
            'images'   => 'required|array',
            'images.*' => 'image|max:2048',
            'parent_option_id' => 'nullable|exists:question_options,id'
        ]);

        if ($request->filled('parent_option_id')) {
            $parentId = $request->parent_option_id;
            $order = \App\Models\QuestionOption::where('parent_option_id', $parentId)->max('order') ?? 0;
            $matched = 0;
            
            foreach ($request->file('images') as $file) {
                $path = $file->store('options', 'public');
                $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $normalize = fn ($v) => \Illuminate\Support\Str::of((string) $v)->lower()->replaceMatches('/[\s\-]+/', '_')->toString();
                
                \App\Models\QuestionOption::create([
                    'question_id' => $question->id,
                    'parent_option_id' => $parentId,
                    'badge' => $normalize($name),
                    'image' => $path,
                    'order' => ++$order,
                    'is_active' => true,
                ]);
                $matched++;
            }
            
            return back()->with('success', "تم إٶافة $matched 6-vHورة كخيارات فرعية جديدة ");
        }

        $normalize = fn ($v) => \Illuminate\Support\Str::of((string) $v)->lower()->replaceMatches('/[\s\-]+/', '_')->toString();

        $options = $question->options()->get();

        $matched   = 0;
        $unmatched = [];

        foreach ($request->file('images') as $file) {
            $name = $normalize(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));

            $option = $options->first(function ($opt) use ($name, $normalize) {
                return $name === $normalize($opt->badge)
                    || $name === $normalize($opt->option_en)
                    || $name === (string) $opt->order;
            });

            if (!$option) {
                $unmatched[] = $file->getClientOriginalName();
                continue;
            }

            if ($option->image) {
                Storage::disk('public')->delete($option->image);
            }

            $option->update(['image' => $file->store('options', 'public')]);
            $matched++;
        }

        $message = "تم رفع {$matched} صورة بنجاح";
        if ($unmatched) {
            $message .= ' — لم يتم ربط: ' . implode('، ', $unmatched);
        }

        return back()->with($unmatched ? 'error' : 'success', $message);
    }

    public function duplicate(Request $request, Question $question)
    {
        // نسخ السؤال مع إمكانية تغيير الوجهة من الـ modal
        $newQuestion = $question->replicate();
        $newQuestion->question_ar = $question->question_ar . ' (نسخة)';
        $newQuestion->order = $question->order + 1;

        // طبّق الخيارات من الـ modal إذا أُرسلت
        if ($request->filled('flow'))        $newQuestion->flow        = $request->flow;
        if ($request->filled('category_id')) $newQuestion->category_id = $request->category_id;
        if ($request->filled('stageing'))    $newQuestion->stageing    = $request->stageing;

        $newQuestion->save();

        // نسخ الخيارات الرئيسية مع الـ sub-options
        $parentOptions = QuestionOption::where('question_id', $question->id)
            ->whereNull('parent_option_id')
            ->orderBy('order', 'asc')
            ->get();

        foreach ($parentOptions as $option) {
            $newOption = $option->replicate();
            $newOption->question_id = $newQuestion->id;
            $newOption->save();

            $subOptions = QuestionOption::where('question_id', $question->id)
                ->where('parent_option_id', $option->id)
                ->orderBy('order', 'asc')
                ->get();

            foreach ($subOptions as $subOption) {
                $newSub = $subOption->replicate();
                $newSub->question_id = $newQuestion->id;
                $newSub->parent_option_id = $newOption->id;
                $newSub->save();
            }
        }

        $targetFlow = $request->current_flow ?? $request->flow ?? request('flow');

        return redirect()
            ->route('questions.index', ['flow' => $targetFlow])
            ->with('success', 'تم نسخ السؤال "' . $question->question_ar . '" بنجاح ✓');
    }

    /**
     * نسخ قسم كامل (فئة) بكل أسئلتها وخياراتها والخيارات الفرعية
     */
    public function duplicateSection(Request $request)
    {
        $request->validate([
            'source_category_id' => 'required|exists:categories,id',
            'target_category_id' => 'required|exists:categories,id',
            'source_step_id'     => 'nullable',
            'target_step_id'     => 'nullable',
            'flow'               => 'nullable|in:valuation,market,both,same',
            'naming_mode'        => 'nullable|in:keep,prefix_copy',
        ]);

        $sourceCategory = Category::findOrFail($request->source_category_id);
        $targetCategory = Category::findOrFail($request->target_category_id);

        $query = Question::where('category_id', $sourceCategory->id);

        // فلترة بالمرحلة المصدر إذا حُددت
        if ($request->filled('source_step_id') && $request->source_step_id !== 'all') {
            if ($request->source_step_id === 'unstaged') {
                $query->whereNull('stageing');
            } else {
                $query->where('stageing', $request->source_step_id);
            }
        }

        // فلترة بالـ flow إذا أُرسل
        if ($request->filled('source_flow') && in_array($request->source_flow, ['valuation', 'market'])) {
            $query->whereIn('flow', [$request->source_flow, 'both']);
        }

        $questions = $query->orderBy('order', 'asc')->orderBy('id', 'asc')->get();

        if ($questions->isEmpty()) {
            return back()->with('error', 'لا توجد أسئلة في القسم المحدد لتنفيذ النسخ.');
        }

        $clonedCount = 0;
        $optionsCount = 0;
        $subOptionsCount = 0;

        DB::transaction(function () use (
            $request,
            $sourceCategory,
            $targetCategory,
            $questions,
            &$clonedCount,
            &$optionsCount,
            &$subOptionsCount
        ) {
            $maxOrder = Question::where('category_id', $targetCategory->id)->max('order') ?? 0;

            foreach ($questions as $question) {
                $newQuestion = $question->replicate();
                $newQuestion->category_id = $targetCategory->id;

                // التسمية
                if ($request->naming_mode === 'prefix_copy' || ($sourceCategory->id === $targetCategory->id && $request->naming_mode !== 'keep')) {
                    $newQuestion->question_ar = $question->question_ar . ' (نسخة)';
                    if ($question->question_en) {
                        $newQuestion->question_en = $question->question_en . ' (Copy)';
                    }
                }

                $maxOrder++;
                $newQuestion->order = $maxOrder;

                // نوع الاستخدام
                if ($request->filled('flow') && in_array($request->flow, ['valuation', 'market', 'both'])) {
                    $newQuestion->flow = $request->flow;
                }

                // المرحلة في الفئة الهدف
                if ($request->filled('target_step_id')) {
                    if ($request->target_step_id === 'unstaged') {
                        $newQuestion->stageing = null;
                    } elseif ($request->target_step_id !== 'keep') {
                        $newQuestion->stageing = $request->target_step_id;
                    }
                    // إذا كان 'keep' يبقى stageing كما هو في السؤال الأصلي
                }

                $newQuestion->save();
                $clonedCount++;

                // نسخ الخيارات والخيارات الفرعية
                $parentOptions = QuestionOption::where('question_id', $question->id)
                    ->whereNull('parent_option_id')
                    ->orderBy('order', 'asc')
                    ->get();

                foreach ($parentOptions as $parentOption) {
                    $newParent = $parentOption->replicate();
                    $newParent->question_id = $newQuestion->id;
                    $newParent->save();
                    $optionsCount++;

                    $subOptions = QuestionOption::where('question_id', $question->id)
                        ->where('parent_option_id', $parentOption->id)
                        ->orderBy('order', 'asc')
                        ->get();

                    foreach ($subOptions as $subOption) {
                        $newSub = $subOption->replicate();
                        $newSub->question_id = $newQuestion->id;
                        $newSub->parent_option_id = $newParent->id;
                        $newSub->save();
                        $subOptionsCount++;
                    }
                }
            }
        });

        $message = "تم بنجاح نسخ قسم \"{$sourceCategory->name_ar}\" إلى \"{$targetCategory->name_ar}\": تم نسخ {$clonedCount} سؤال، و{$optionsCount} خيار، و{$subOptionsCount} خيار فرعي بنجاح ✓";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'count'   => $clonedCount,
                'target_category_id' => $targetCategory->id,
            ]);
        }

        $targetFlow = $request->current_flow ?? ($request->filled('flow') && $request->flow !== 'same' ? $request->flow : request('flow'));

        return redirect()
            ->route('questions.index', ['flow' => $targetFlow])
            ->with('success', $message);
    }
}
