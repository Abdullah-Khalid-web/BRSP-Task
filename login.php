<?php
include 'db_connection.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email = $_POST['email'];
    $password = $_POST['password'];

    $sql = "SELECT * FROM users WHERE email='$email'";
    $result = mysqli_query($conn, $sql);

    if (mysqli_num_rows($result) == 0) {
        echo "<script>alert('Email Didn't Exist!');</script>";
    } else {
        $row = mysqli_fetch_assoc($result);

        if (password_verify($password, $row['password'])) {
            echo "<script>alert('Login in successful!');
            window.location.href='index.php';</script>";

        } else {
            echo "<script>alert('Invalid password!');</script>";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BRSP Task Log In</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f4f4f4;
        }
        header {
            background-color: #333;
            color: white;
            padding: 5px 0;
        }
        nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1200px;
            margin: auto;
        }

        nav h1 {
            margin-left: 20px;
        }
                nav h1 a {
            color: white;
            text-decoration: none;
        }
        nav h1 a:hover{
            color: #9c9393ff;
            text-decoration: underline;
            transition: 0.3s ;
        }
        nav ul {
            list-style-type: none;
            margin-right: 20px;
        }
        nav ul li {
            display: inline;
            margin-left: 20px;
        }
        nav ul li a {
            color: white;
            text-decoration: none;
        }
        main {
            padding: 20px;
            min-height: 70vh;
        }
        main h1 {
            text-align: center;
            margin-bottom: 20px;
        }
        footer {
            text-align: center;
            padding: 10px 0;
            background-color: #333;
            color: white;
        }
        form {
            max-width: 400px;
            margin: auto;
            background-color: white;
            padding: 20px;
            border-radius: 5px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            
        }
        form label {
            display: block;
            margin-bottom: 10px;
        }
        form input {
            width: 100%;
            padding: 10px 0;
            margin-bottom: 20px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }
        form button {
            width: 100%;
            padding: 10px;
            background-color: #333;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }
        form button:hover {
            background-color: #555;
        }
    </style>
</head>
<body>
    <header>
        <nav>
            <div>
                <h1><a href="index.php">BRSP Task</a></h1> 
            </div>
            <div>
                <ul>
                    <li><a href="index.php">Home</a></li>
                    <li><a href="login.php">login</a></li>
                    <li><a href="Signup.php">Signup</a></li>
                </ul>
            </div>

        </nav>
    </header> 
    <main>
        <h1>Log in</h1>
        <form action="" method="post">
            <label for="email">Email:</label>
            <input type="email" id="email" name="email" required><br><br>

            <label for="password">Password:</label>
            <input type="password" id="password" name="password" required><br><br>

            <button type="submit">Login in</button>
        </form>
    </main>
    <footer>
        <p>&copy; 2025 BRSP Task.</p>  
    </footer>
</body>
</html>