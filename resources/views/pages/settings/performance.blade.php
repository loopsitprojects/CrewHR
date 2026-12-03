<form action="{{ route('settings.save') }}" method="POST" class="space-y-6">
    @csrf
    <input type="hidden" name="active_module" value="performance">

    <!-- 1. Performance Appraisal Engine -->
    <div class="bg-white dark:bg-[#152038] rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm space-y-5">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-orange-50 dark:bg-orange-950/60 text-orange-600 dark:text-orange-400 flex items-center justify-center border border-orange-100 dark:border-orange-900/60">
                    <i class="ph ph-award text-lg"></i>
                </div>
                <div>
                    <h2 class="text-sm font-black text-slate-900 dark:text-white">Performance Appraisals & Evaluation Cycles</h2>
                    <p class="text-[11px] font-semibold text-slate-400">Configure employee review periods, rating scoring scales & increment eligibility</p>
                </div>
            </div>
            <span class="bg-orange-50 dark:bg-orange-950/60 text-orange-700 dark:text-orange-300 text-[10px] font-extrabold px-2.5 py-1 rounded-full border border-orange-200/60 dark:border-orange-900/60">KPI Engine</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs font-semibold">
            <div>
                <label class="block text-slate-700 dark:text-slate-300 mb-1 font-bold">Appraisal Review Frequency</label>
                <select name="appraisal_frequency" class="w-full border-slate-200 dark:border-slate-700 rounded-xl text-xs font-bold bg-slate-50 dark:bg-[#1e2d4d] text-slate-900 dark:text-white p-2.5">
                    <option value="Annual" {{ ($settingsRaw['appraisal_frequency'] ?? 'Annual') == 'Annual' ? 'selected' : '' }}>Annual Review (Year-End)</option>
                    <option value="Bi-annual" {{ ($settingsRaw['appraisal_frequency'] ?? '') == 'Bi-annual' ? 'selected' : '' }}>Bi-annual (Every 6 Months)</option>
                    <option value="Quarterly" {{ ($settingsRaw['appraisal_frequency'] ?? '') == 'Quarterly' ? 'selected' : '' }}>Quarterly Reviews</option>
                </select>
            </div>

            <div>
                <label class="block text-slate-700 dark:text-slate-300 mb-1 font-bold">Rating Scoring Scale Maximum</label>
                <select name="rating_scale_max" class="w-full border-slate-200 dark:border-slate-700 rounded-xl text-xs font-bold bg-slate-50 dark:bg-[#1e2d4d] text-slate-900 dark:text-white p-2.5">
                    <option value="5" {{ ($settingsRaw['rating_scale_max'] ?? '5') == '5' ? 'selected' : '' }}>5-Point Rating Scale (1 to 5 Stars)</option>
                    <option value="10" {{ ($settingsRaw['rating_scale_max'] ?? '') == '10' ? 'selected' : '' }}>10-Point Score Scale</option>
                    <option value="100" {{ ($settingsRaw['rating_scale_max'] ?? '') == '100' ? 'selected' : '' }}>100% Percentage Scale</option>
                </select>
            </div>

            <div>
                <label class="block text-slate-700 dark:text-slate-300 mb-1 font-bold">Min Rating for Salary Increment Eligibility</label>
                <input type="number" step="0.1" name="min_rating_for_increment" value="{{ $settingsRaw['min_rating_for_increment'] ?? '3.5' }}" class="w-full border-slate-200 dark:border-slate-700 rounded-xl text-xs font-bold bg-slate-50 dark:bg-[#1e2d4d] text-slate-900 dark:text-white p-2.5">
            </div>
        </div>

        <div class="pt-3 border-t border-slate-100 dark:border-slate-800 space-y-3 text-xs font-bold text-slate-700 dark:text-slate-300">
            <label class="flex items-center gap-2.5 p-3 rounded-xl bg-slate-50 dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 cursor-pointer">
                <input type="checkbox" name="self_appraisal_enabled" value="1" {{ ($settingsRaw['self_appraisal_enabled'] ?? '1') == '1' ? 'checked' : '' }} class="rounded border-slate-300 text-orange-600 focus:ring-orange-500">
                <div>
                    <span class="text-slate-900 dark:text-white font-extrabold block">Enable Self-Appraisal Step</span>
                    <span class="text-[11px] font-normal text-slate-400">Require staff members to submit a self-assessment evaluation before manager review</span>
                </div>
            </label>

            <label class="flex items-center gap-2.5 p-3 rounded-xl bg-slate-50 dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 cursor-pointer">
                <input type="checkbox" name="peer_reviews_enabled" value="1" {{ ($settingsRaw['peer_reviews_enabled'] ?? '0') == '1' ? 'checked' : '' }} class="rounded border-slate-300 text-orange-600 focus:ring-orange-500">
                <div>
                    <span class="text-slate-900 dark:text-white font-extrabold block">Enable 360° Peer Reviews</span>
                    <span class="text-[11px] font-normal text-slate-400">Allow team peers and subordinates to submit anonymous evaluation feedback</span>
                </div>
            </label>
        </div>
    </div>

    <!-- 2. Review Sub-Categories (Quarterly & Bi-Annual) -->
    @php
        $defaultQuarterlyCats = [
            ['code' => 'Q1', 'title' => 'Quarter 1 (Q1)', 'sub' => 'Apr – Jun'],
            ['code' => 'Q2', 'title' => 'Quarter 2 (Q2)', 'sub' => 'Jul – Sep'],
            ['code' => 'Q3', 'title' => 'Quarter 3 (Q3)', 'sub' => 'Oct – Dec'],
            ['code' => 'Q4', 'title' => 'Quarter 4 (Q4)', 'sub' => 'Jan – Mar'],
        ];
        $defaultBiannualCats = [
            ['code' => 'H1', 'title' => 'Half 1 (H1)', 'sub' => 'Apr – Sep (Mid-Year)'],
            ['code' => 'H2', 'title' => 'Half 2 (H2)', 'sub' => 'Oct – Mar (Year-End)'],
        ];
        $savedQuarterlyCats = json_decode($settingsRaw['appraisal_quarterly_categories'] ?? '[]', true);
        $savedBiannualCats = json_decode($settingsRaw['appraisal_biannual_categories'] ?? '[]', true);
        $initialQuarterlyCats = !empty($savedQuarterlyCats) ? $savedQuarterlyCats : $defaultQuarterlyCats;
        $initialBiannualCats = !empty($savedBiannualCats) ? $savedBiannualCats : $defaultBiannualCats;
    @endphp
    <div class="bg-white dark:bg-[#152038] rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm space-y-5"
         x-data="{
             quarterlyCats: @js($initialQuarterlyCats),
             biannualCats: @js($initialBiannualCats),
             addQuarterly() {
                 const n = this.quarterlyCats.length + 1;
                 this.quarterlyCats.push({ code: 'Q' + n, title: 'Quarter ' + n + ' (Q' + n + ')', sub: '' });
             },
             removeQuarterly(idx) {
                 this.quarterlyCats.splice(idx, 1);
             },
             addBiannual() {
                 const n = this.biannualCats.length + 1;
                 this.biannualCats.push({ code: 'H' + n, title: 'Half ' + n + ' (H' + n + ')', sub: '' });
             },
             removeBiannual(idx) {
                 this.biannualCats.splice(idx, 1);
             }
         }">
        <input type="hidden" name="appraisal_quarterly_categories" :value="JSON.stringify(quarterlyCats)">
        <input type="hidden" name="appraisal_biannual_categories" :value="JSON.stringify(biannualCats)">

        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 flex items-center justify-center border border-blue-100 dark:border-blue-900/60">
                    <i class="ph ph-squares-four text-lg"></i>
                </div>
                <div>
                    <h2 class="text-sm font-black text-slate-900 dark:text-white">Review Sub-Categories</h2>
                    <p class="text-[11px] font-semibold text-slate-400">Add, rename, edit, or delete sub-categories for Quarterly and Bi-Annual Reviews</p>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Quarterly Sub-Categories -->
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 dark:text-slate-300">Quarterly Reviews</h3>
                    <button type="button" @click="addQuarterly()" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-blue-50 hover:bg-blue-100 text-blue-600 dark:bg-blue-950/60 dark:text-blue-300 cursor-pointer">
                        + Add Category
                    </button>
                </div>
                <div class="space-y-2">
                    <template x-for="(item, idx) in quarterlyCats" :key="idx">
                        <div class="grid grid-cols-12 gap-2 items-center p-2.5 rounded-xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200/80 dark:border-slate-800">
                            <input type="text" x-model="item.code" placeholder="Code" class="col-span-2 px-2 py-1.5 rounded-lg text-xs font-bold bg-white dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white">
                            <input type="text" x-model="item.title" placeholder="Title" class="col-span-5 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white">
                            <input type="text" x-model="item.sub" placeholder="Period (e.g. Apr – Jun)" class="col-span-4 px-2.5 py-1.5 rounded-lg text-xs bg-white dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300">
                            <button type="button" @click="removeQuarterly(idx)" class="col-span-1 p-1.5 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-lg cursor-pointer flex items-center justify-center" title="Delete">
                                <i class="ph ph-trash text-sm"></i>
                            </button>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Bi-Annual Sub-Categories -->
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 dark:text-slate-300">Bi-Annual Reviews</h3>
                    <button type="button" @click="addBiannual()" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-blue-50 hover:bg-blue-100 text-blue-600 dark:bg-blue-950/60 dark:text-blue-300 cursor-pointer">
                        + Add Category
                    </button>
                </div>
                <div class="space-y-2">
                    <template x-for="(item, idx) in biannualCats" :key="idx">
                        <div class="grid grid-cols-12 gap-2 items-center p-2.5 rounded-xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200/80 dark:border-slate-800">
                            <input type="text" x-model="item.code" placeholder="Code" class="col-span-2 px-2 py-1.5 rounded-lg text-xs font-bold bg-white dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white">
                            <input type="text" x-model="item.title" placeholder="Title" class="col-span-5 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white">
                            <input type="text" x-model="item.sub" placeholder="Period (e.g. Apr – Sep)" class="col-span-4 px-2.5 py-1.5 rounded-lg text-xs bg-white dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300">
                            <button type="button" @click="removeBiannual(idx)" class="col-span-1 p-1.5 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-lg cursor-pointer flex items-center justify-center" title="Delete">
                                <i class="ph ph-trash text-sm"></i>
                            </button>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- Save Actions -->
    <div class="flex justify-end pt-2">
        <button type="submit" class="bg-orange-600 hover:bg-orange-700 text-white px-6 py-2.5 rounded-xl text-xs font-bold flex items-center gap-2 shadow-md shadow-orange-500/20 transition-all cursor-pointer">
            <i class="ph ph-floppy-disk text-base"></i>
            <span>Save Performance Settings</span>
        </button>
    </div>
</form>
