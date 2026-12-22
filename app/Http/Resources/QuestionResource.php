<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use  App\Helpers\Helper;

class QuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = strtolower($request->header('Accept-Language', 'en'));

        return [
            'id'            => $this->id,
            'category_id'   => $this->category_id,
            'category_name' => $locale === 'ar' ? ($this->category->name_ar ?? '') : ($this->category->name_en ?? ''),

            'label'      => $locale === 'ar' ? $this->question_ar : $this->question_en,
            'hint' => $this->settings['hint'][$locale] ?? null,
            'titleDescription' => $this->settings['titleDescription'][$locale] ?? null,
            'description'   => $locale === 'ar' ? $this->description_ar : $this->description_en,

            'type'          => $this->type,
            'is_required'   => (bool) $this->is_required,
            'status'        => (bool) ($this->is_active ?? true),
            'order'         => (int) $this->order,

            // slider
            'min_value'     => $this->min_value,
            'max_value'     => $this->max_value,
            'step'          => $this->step,
            'addSearch' => $this->settings['addSearch'] ?? false,
            'useCupertinoPicker' => $this->settings['useCupertinoPicker'] ?? false,

            'options' => QuestionOptionResource::collection($this->options()->get() ?? collect()),
        ];
    }
}
