<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ОНМК Регистрация</title>

    <!-- Google Font: Source Sans Pro -->
    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="/js/plugins/fontawesome-free/css/all.min.css">
    <!-- icheck bootstrap -->
    <link rel="stylesheet" href="/js/plugins/icheck-bootstrap/icheck-bootstrap.min.css">
    <!-- Theme style -->
    <link rel="stylesheet" href="/css/adminlte.min.css">
    <script>
        (function () {
            try {
                var root = document.documentElement;
                var scale = localStorage.getItem('onmk_a11y_font_scale');
                if (scale !== '100' && scale !== '125' && scale !== '150') {
                    scale = '100';
                }
                root.classList.remove('a11y-font-100', 'a11y-font-125', 'a11y-font-150');
                root.classList.add('a11y-font-' + scale);
                if (localStorage.getItem('onmk_a11y_high_contrast') === '1') {
                    root.classList.add('a11y-high-contrast');
                }
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="{{ asset('css/accessibility.css') }}">
</head>
<body class="hold-transition login-page">
<div class="login-box">
    <div class="login-logo">
        <a href="{{route('auth.register')}}">Регистрация</a>
    </div>

    <div class="callout callout-warning">
        Email адрес можно не заполнять , в случае заполнения на него будет отправлено письмо с параметрами авторизации
        (мы не храним ваш email).
    </div>

    <!-- /.login-logo -->
    <div class="card">
        <div class="card-body login-card-body">
            <form method="POST" action="{{route('auth.register') }}">
                @csrf
                <div class="form-group row">
                    <div class="col-md-12">
                        <input id="login" class="form-control @error('login') is-invalid @enderror"
                               name="login" placeholder="{{ __('Логин') }}"
                               value="{{ old('login', $login ?? '') }}" readonly>
                        @error('login')
                        <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                        @enderror
                    </div>
                </div>

                <div class="form-group row">
                    <div class="col-md-12">
                        <input id="password" type="password" placeholder="{{ __('Пароль') }}"
                               class="form-control @error('password') is-invalid @enderror" name="password" required
                               autocomplete="new-password">
                        @error('password')
                        <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                        @enderror
                    </div>
                </div>

                <div class="form-group row">
                    <div class="col-md-12">
                        <input id="password-confirm" type="password" placeholder="{{ __('Подтверждение пароля') }}"
                               class="form-control" name="password_confirmation"
                               required autocomplete="new-password">
                    </div>
                </div>


                <div class="form-group row">
                    <div class="col-md-12">
                        <input id="mail" type="email" class="form-control @error('mail') is-invalid @enderror"
                               name="mail" placeholder="{{ __('E-mail') }} (не обязательно)"
                               value="{{ old('mail') }}">
                        @error('mail')
                        <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                        @enderror
                    </div>
                </div>

                <div class="form-group row mb-0">
                    <div class="col-md-6 offset-md-4">
                        <button type="submit" class="btn btn-primary">
                            {{ __('Зарегистрироваться') }}
                        </button>
                    </div>
                </div>
            </form>


        </div>
        <!-- /.login-card-body -->
    </div>
</div>
<!-- /.login-box -->

<!-- jQuery -->
<script src="/js/plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="/js/plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- AdminLTE App -->
<script src="/js/adminlte.min.js"></script>
@include('layouts.accessibility')
<script src="{{ asset('js/accessibility.js') }}" defer></script>
</body>
</html>
