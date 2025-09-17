<?php

namespace App\Http\Controllers;

use App\Models\County;
use App\Models\Constituency;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function getCounties()
    {
        $counties = County::orderBy('county_name')->get();
        return response()->json(['status' => 200, 'counties' => $counties]);
    }

    public function getConstituencies(Request $request)
    {
        $request->validate([
            'county_id' => 'required|integer|exists:counties,id'
        ]);

        $constituencies = Constituency::where('county_id', $request->county_id)
            ->orderBy('constituency_name')
            ->get();

        return response()->json(['status' => 200, 'constituencies' => $constituencies]);
    }
}