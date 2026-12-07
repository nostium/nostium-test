<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ActivityController
{
    public function index()
    {
        return Activity::orderBy('id')->paginate(50);
    }

    public function store(Request $request)
    {
        return response()->json(Activity::create($this->validate($request)), 201);
    }

    public function update(Request $request, Activity $activity)
    {
        $activity->update($this->validate($request, $activity));

        return $activity;
    }

    public static function rules(?Activity $activity = null): array
    {
        $uniqueName = Rule::unique('activities', 'name');
        if ($activity) {
            $uniqueName->ignore($activity);
        }

        return [
            'name' => ['required', 'string', 'max:255', $uniqueName],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'min_people' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'max_people' => ['required', 'integer', 'gte:min_people', 'max:2147483647'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'active' => ['required', 'boolean'],
        ];
    }

    private function validate(Request $request, ?Activity $activity = null): array
    {
        $rules = self::rules($activity);
        $data = $request->only(array_keys($rules));

        return Validator::make($data + ($activity?->only(array_keys($rules)) ?? []), $rules)->validate();
    }
}
