@extends(backpack_view('blank'))

@section('title', 'Edit Keyword - ' . $keywordMaster->keyword)

@section('content')

<div class="container-fluid">
    <x-ui.page-header title="Edit Keyword" pretitle="Utilities · Keywords" :pretitle-url="route('utils.keyword-master.index')" />
    <div class="row">
        <div class="col-12">


            <div class="card">

                <div class="card-header"><h3 class="card-title">Details</h3></div>

                <div class="card-body">

                    <form method="POST" action="{{ backpack_url('utils/keyword-master/' . $keywordMaster->id) }}">

                        @csrf
                        @method('PUT')

                        <div class="row">

                            {{-- Code --}}
                            <div class="col-md-3 mb-3">
                                <label for="f-code">
                                    Code
                                    <span class="text-danger">*</span>
                                </label>

                                <input id="f-code" type="text" name="code" class="form-control"
                                    value="{{ old('code', $keywordMaster->code) }}" required minlength="3"
                                    maxlength="50">

                                <div id="codeError" class="text-danger mt-1">
                                </div>
                            </div>

                            {{-- Keyword --}}
                            <div class="col-md-3 mb-3">
                                <label for="f-keyword">
                                    Keyword
                                    <span class="text-danger">*</span>
                                </label>

                                <input id="f-keyword" type="text" name="keyword" class="form-control"
                                    value="{{ old('keyword', $keywordMaster->keyword) }}" required maxlength="255">
                            </div>

                            {{-- Description --}}
                            <div class="col-md-3 mb-3">
                                <label for="f-description">Description</label>

                                <input id="f-description" type="text" name="description" class="form-control"
                                    value="{{ old('description', $keywordMaster->description) }}">
                            </div>
                            {{-- Is Active --}}
                            <div class="col-md-1 mb-3">

                                <label for="f-is_active" class="form-label">
                                    Is Active?
                                </label>

                                <div class="form-check form-switch">

                                    <input type="hidden" name="is_active" value="0">

                                    <input id="f-is_active" type="checkbox" name="is_active" value="1" class="form-check-input" {{
                                        old('is_active', $keywordMaster->is_active) ? 'checked' : '' }}>

                                </div>

                            </div>

                            {{-- Is Recursive --}}
                            <div class="col-md-2 mb-3">

                                <label for="f-is_recursive" class="form-label">
                                    Is Recursive?
                                </label>

                                <div class="form-check form-switch">

                                    <input type="hidden" name="is_recursive" value="0">

                                    <input id="f-is_recursive" type="checkbox" name="is_recursive" value="1" class="form-check-input" {{
                                        old('is_recursive', $keywordMaster->is_recursive) ? 'checked' : '' }}>

                                </div>

                            </div>

                            {{-- Details --}}
                            <div class="col-md-4 mb-3">
                                <label for="f-details">Details</label>

                                <textarea id="f-details" name="details" rows="4"
                                    class="form-control">{{ old('details', $keywordMaster->details) }}</textarea>

                            </div>

                            {{-- Status: the "Is Active?" switch is the one flag; status follows it (DEC-207 F-04) --}}



                        </div>

                        <div class="mt-4">

                            <button type="submit" class="btn btn-success btn-lg px-5">

                                <i class="la la-save"></i>
                                Update Keyword

                            </button>

                            <a href="{{ backpack_url('utils/keyword-master') }}" class="btn btn-secondary btn-lg">

                                Cancel

                            </a>

                        </div>

                    </form>

                </div>
            </div>

        </div>
    </div>


</div>
@endsection

@push('after_scripts')

<script>
    $('input[name="code"]').on('input', function () {

    let value = this.value.trim();
    let error = $('#codeError');

    if (value.length > 0 && value.length < 3) {

        error.text('Code must be at least 3 characters');

    } else if (value.length > 50) {

        error.text('Code cannot exceed 50 characters');

    } else {

        error.text('');
    }

});

$('form').on('submit', function(e){

    let code = $('input[name="code"]').val().trim();

    if(code.length < 3 || code.length > 50){

        e.preventDefault();

        $('#codeError').text(
            'Code must be between 3 and 50 characters'
        );
    }

});
</script>

@endpush