import random
import mysql.connector
from datetime import datetime

# Database connection configuration
db_config = {
    'host': 'localhost',
    'user': 'root',
    'password': '',
    'database': 'clearance'
}

# Define which students will have failed units (2 per course)
FAILED_STUDENTS = {
    'CS': ['G126/002/2022', 'G126/015/2022'],  # Computer Science - 2 students with fails
    'BIT': ['G127/005/2022', 'G127/018/2022'],  # BIT - 2 students with fails
    'EDS': ['EDS/003/2022', 'EDS/012/2022'],    # Education Science - 2 students with fails
    'EDA': ['EDA/007/2022', 'EDA/020/2022']     # Education Arts - 2 students with fails
}

# Course units mapping (full version)
COURSE_UNITS = {
    'BIT': {
        'course_name': 'Information Technology',
        'units': [
            # Year 1 - Semester 1
            ('BIT101', 'Introduction to Information Technology', 1, 1),
            ('BIT102', 'Computer Applications', 1, 1),
            ('BIT103', 'Programming Fundamentals', 1, 1),
            ('BIT104', 'Mathematics for Computing', 1, 1),
            ('BIT105', 'Communication Skills', 1, 1),
            ('BIT106', 'Introduction to Operating Systems', 1, 1),
            # Year 1 - Semester 2
            ('BIT107', 'Object Oriented Programming', 1, 2),
            ('BIT108', 'Database Systems', 1, 2),
            ('BIT109', 'Web Development Fundamentals', 1, 2),
            ('BIT110', 'Discrete Mathematics', 1, 2),
            ('BIT111', 'Digital Electronics', 1, 2),
            ('BIT112', 'Accounting Principles', 1, 2),
            # Year 2 - Semester 1
            ('BIT201', 'Data Structures and Algorithms', 2, 1),
            ('BIT202', 'Advanced Database Systems', 2, 1),
            ('BIT203', 'Computer Networks', 2, 1),
            ('BIT204', 'System Analysis and Design', 2, 1),
            ('BIT205', 'Statistics for IT', 2, 1),
            ('BIT206', 'Human Computer Interaction', 2, 1),
            # Year 2 - Semester 2
            ('BIT207', 'Software Engineering', 2, 2),
            ('BIT208', 'Network Security', 2, 2),
            ('BIT209', 'Mobile Application Development', 2, 2),
            ('BIT210', 'E-Commerce', 2, 2),
            ('BIT211', 'Research Methods', 2, 2),
            ('BIT212', 'IT Project Management', 2, 2),
            # Year 3 - Semester 1
            ('BIT301', 'Cloud Computing', 3, 1),
            ('BIT302', 'Data Mining and Warehousing', 3, 1),
            ('BIT303', 'Enterprise Resource Planning', 3, 1),
            ('BIT304', 'Cyber Security', 3, 1),
            ('BIT305', 'Artificial Intelligence', 3, 1),
            ('BIT306', 'Multimedia Systems', 3, 1),
            # Year 3 - Semester 2
            ('BIT307', 'Big Data Analytics', 3, 2),
            ('BIT308', 'Internet of Things', 3, 2),
            ('BIT309', 'IT Strategy and Governance', 3, 2),
            ('BIT310', 'Computer Graphics', 3, 2),
            ('BIT311', 'Business Intelligence', 3, 2),
            ('BIT312', 'Ethical Hacking', 3, 2),
            # Year 4 - Semester 1
            ('BIT401', 'Project Management', 4, 1),
            ('BIT402', 'IT Innovation and Entrepreneurship', 4, 1),
            ('BIT403', 'Advanced Networking', 4, 1),
            ('BIT404', 'Information Security Management', 4, 1),
            ('BIT405', 'Research Project Part 1', 4, 1),
            ('BIT406', 'Professional Ethics', 4, 1),
            # Year 4 - Semester 2
            ('BIT407', 'Research Project Part 2', 4, 2),
            ('BIT408', 'IT Audit and Control', 4, 2),
            ('BIT409', 'Knowledge Management', 4, 2),
            ('BIT410', 'Technology Trends', 4, 2),
            ('BIT411', 'Business Process Reengineering', 4, 2),
            ('BIT412', 'Industrial Attachment', 4, 2)
        ]
    },
    'CS': {
        'course_name': 'Computer Science',
        'units': [
            # Year 1 - Semester 1
            ('CS101', 'Introduction to Computer Science', 1, 1),
            ('CS102', 'Programming Fundamentals', 1, 1),
            ('CS103', 'Discrete Mathematics', 1, 1),
            ('CS104', 'Calculus I', 1, 1),
            ('CS105', 'Communication Skills', 1, 1),
            ('CS106', 'Digital Logic Design', 1, 1),
            # Year 1 - Semester 2
            ('CS107', 'Object Oriented Programming', 1, 2),
            ('CS108', 'Data Structures', 1, 2),
            ('CS109', 'Calculus II', 1, 2),
            ('CS110', 'Computer Organization', 1, 2),
            ('CS111', 'Linear Algebra', 1, 2),
            ('CS112', 'Probability and Statistics', 1, 2),
            # Year 2 - Semester 1
            ('CS201', 'Algorithms', 2, 1),
            ('CS202', 'Database Systems', 2, 1),
            ('CS203', 'Operating Systems', 2, 1),
            ('CS204', 'Software Engineering', 2, 1),
            ('CS205', 'Computer Networks', 2, 1),
            ('CS206', 'Theory of Computation', 2, 1),
            # Year 2 - Semester 2
            ('CS207', 'Compiler Design', 2, 2),
            ('CS208', 'Web Technologies', 2, 2),
            ('CS209', 'Computer Graphics', 2, 2),
            ('CS210', 'System Analysis and Design', 2, 2),
            ('CS211', 'Numerical Methods', 2, 2),
            ('CS212', 'Research Methods', 2, 2),
            # Year 3 - Semester 1
            ('CS301', 'Artificial Intelligence', 3, 1),
            ('CS302', 'Machine Learning', 3, 1),
            ('CS303', 'Cyber Security', 3, 1),
            ('CS304', 'Distributed Systems', 3, 1),
            ('CS305', 'Human Computer Interaction', 3, 1),
            ('CS306', 'Parallel Computing', 3, 1),
            # Year 3 - Semester 2
            ('CS307', 'Data Mining', 3, 2),
            ('CS308', 'Cloud Computing', 3, 2),
            ('CS309', 'Mobile Computing', 3, 2),
            ('CS310', 'Computer Vision', 3, 2),
            ('CS311', 'Information Retrieval', 3, 2),
            ('CS312', 'Natural Language Processing', 3, 2),
            # Year 4 - Semester 1
            ('CS401', 'Research Project Part 1', 4, 1),
            ('CS402', 'Advanced Algorithms', 4, 1),
            ('CS403', 'Big Data Analytics', 4, 1),
            ('CS404', 'Internet of Things', 4, 1),
            ('CS405', 'Blockchain Technology', 4, 1),
            ('CS406', 'Professional Ethics', 4, 1),
            # Year 4 - Semester 2
            ('CS407', 'Research Project Part 2', 4, 2),
            ('CS408', 'Deep Learning', 4, 2),
            ('CS409', 'Quantum Computing', 4, 2),
            ('CS410', 'Software Quality Assurance', 4, 2),
            ('CS411', 'IT Entrepreneurship', 4, 2),
            ('CS412', 'Industrial Attachment', 4, 2)
        ]
    },
    'EDS': {
        'course_name': 'Bachelor of Education Science',
        'units': [
            # Year 1 - Semester 1
            ('EDS101', 'Introduction to Education', 1, 1),
            ('EDS102', 'Educational Psychology', 1, 1),
            ('EDS103', 'History of Education', 1, 1),
            ('EDS104', 'Philosophy of Education', 1, 1),
            ('EDS105', 'Sociology of Education', 1, 1),
            ('EDS106', 'Communication Skills', 1, 1),
            # Year 1 - Semester 2
            ('EDS107', 'Curriculum Development', 1, 2),
            ('EDS108', 'Comparative Education', 1, 2),
            ('EDS109', 'Educational Technology', 1, 2),
            ('EDS110', 'General Methods of Teaching', 1, 2),
            ('EDS111', 'Developmental Psychology', 1, 2),
            ('EDS112', 'Introduction to Special Needs Education', 1, 2),
            # Year 2 - Semester 1
            ('EDS201', 'Measurement and Evaluation', 2, 1),
            ('EDS202', 'Guidance and Counseling', 2, 1),
            ('EDS203', 'Educational Administration', 2, 1),
            ('EDS204', 'Teaching Methods (Science)', 2, 1),
            ('EDS205', 'Biology Education', 2, 1),
            ('EDS206', 'Chemistry Education', 2, 1),
            # Year 2 - Semester 2
            ('EDS207', 'Physics Education', 2, 2),
            ('EDS208', 'Mathematics Education', 2, 2),
            ('EDS209', 'Geography Education', 2, 2),
            ('EDS210', 'Educational Research Methods', 2, 2),
            ('EDS211', 'Child Development', 2, 2),
            ('EDS212', 'ICT in Education', 2, 2),
            # Year 3 - Semester 1
            ('EDS301', 'Microteaching', 3, 1),
            ('EDS302', 'Classroom Management', 3, 1),
            ('EDS303', 'Educational Statistics', 3, 1),
            ('EDS304', 'Science Laboratory Management', 3, 1),
            ('EDS305', 'Environmental Education', 3, 1),
            ('EDS306', 'Inclusive Education', 3, 1),
            # Year 3 - Semester 2
            ('EDS307', 'Teaching Practice I', 3, 2),
            ('EDS308', 'Educational Media', 3, 2),
            ('EDS309', 'Action Research', 3, 2),
            ('EDS310', 'Assessment for Learning', 3, 2),
            ('EDS311', 'Life Skills Education', 3, 2),
            ('EDS312', 'Gender Issues in Education', 3, 2),
            # Year 4 - Semester 1
            ('EDS401', 'Research Project', 4, 1),
            ('EDS402', 'Education Policy Analysis', 4, 1),
            ('EDS403', 'Economics of Education', 4, 1),
            ('EDS404', 'School Leadership', 4, 1),
            ('EDS405', 'Special Needs Education', 4, 1),
            ('EDS406', 'Comparative Curriculum', 4, 1),
            # Year 4 - Semester 2
            ('EDS407', 'Teaching Practice II', 4, 2),
            ('EDS408', 'Professional Ethics', 4, 2),
            ('EDS409', 'Educational Innovations', 4, 2),
            ('EDS410', 'Educational Planning', 4, 2),
            ('EDS411', 'Entrepreneurship in Education', 4, 2),
            ('EDS412', 'Global Trends in Education', 4, 2)
        ]
    },
    'EDA': {
        'course_name': 'Bachelor of Education Arts',
        'units': [
            # Year 1 - Semester 1
            ('EDA101', 'Introduction to Education', 1, 1),
            ('EDA102', 'Educational Psychology', 1, 1),
            ('EDA103', 'History of Education', 1, 1),
            ('EDA104', 'Philosophy of Education', 1, 1),
            ('EDA105', 'Sociology of Education', 1, 1),
            ('EDA106', 'Communication Skills', 1, 1),
            # Year 1 - Semester 2
            ('EDA107', 'Curriculum Development', 1, 2),
            ('EDA108', 'Comparative Education', 1, 2),
            ('EDA109', 'Educational Technology', 1, 2),
            ('EDA110', 'General Methods of Teaching', 1, 2),
            ('EDA111', 'Developmental Psychology', 1, 2),
            ('EDA112', 'Introduction to Special Needs Education', 1, 2),
            # Year 2 - Semester 1
            ('EDA201', 'Measurement and Evaluation', 2, 1),
            ('EDA202', 'Guidance and Counseling', 2, 1),
            ('EDA203', 'Educational Administration', 2, 1),
            ('EDA204', 'English Language Teaching', 2, 1),
            ('EDA205', 'Kiswahili Teaching Methods', 2, 1),
            ('EDA206', 'Literature in English', 2, 1),
            # Year 2 - Semester 2
            ('EDA207', 'History Teaching Methods', 2, 2),
            ('EDA208', 'Geography Teaching Methods', 2, 2),
            ('EDA209', 'Religious Education', 2, 2),
            ('EDA210', 'Educational Research Methods', 2, 2),
            ('EDA211', 'Child Development', 2, 2),
            ('EDA212', 'ICT in Education', 2, 2),
            # Year 3 - Semester 1
            ('EDA301', 'Microteaching', 3, 1),
            ('EDA302', 'Classroom Management', 3, 1),
            ('EDA303', 'Educational Statistics', 3, 1),
            ('EDA304', 'Creative Arts Education', 3, 1),
            ('EDA305', 'Environmental Education', 3, 1),
            ('EDA306', 'Inclusive Education', 3, 1),
            # Year 3 - Semester 2
            ('EDA307', 'Teaching Practice I', 3, 2),
            ('EDA308', 'Educational Media', 3, 2),
            ('EDA309', 'Action Research', 3, 2),
            ('EDA310', 'Assessment for Learning', 3, 2),
            ('EDA311', 'Life Skills Education', 3, 2),
            ('EDA312', 'Gender Issues in Education', 3, 2),
            # Year 4 - Semester 1
            ('EDA401', 'Research Project', 4, 1),
            ('EDA402', 'Education Policy Analysis', 4, 1),
            ('EDA403', 'Economics of Education', 4, 1),
            ('EDA404', 'School Leadership', 4, 1),
            ('EDA405', 'Special Needs Education', 4, 1),
            ('EDA406', 'Comparative Curriculum', 4, 1),
            # Year 4 - Semester 2
            ('EDA407', 'Teaching Practice II', 4, 2),
            ('EDA408', 'Professional Ethics', 4, 2),
            ('EDA409', 'Educational Innovations', 4, 2),
            ('EDA410', 'Educational Planning', 4, 2),
            ('EDA411', 'Entrepreneurship in Education', 4, 2),
            ('EDA412', 'Global Trends in Education', 4, 2)
        ]
    }
}

def get_students_by_course(connection, course_prefix):
    """Fetch students for a specific course based on reg_number pattern"""
    cursor = connection.cursor(dictionary=True)
    if course_prefix == 'G126':  # Computer Science
        query = "SELECT reg_number FROM students WHERE reg_number LIKE 'G126/%'"
    elif course_prefix == 'G127':  # BIT
        query = "SELECT reg_number FROM students WHERE reg_number LIKE 'G127/%'"
    elif course_prefix == 'EDS':  # Education Science
        query = "SELECT reg_number FROM students WHERE reg_number LIKE 'EDS/%'"
    elif course_prefix == 'EDA':  # Education Arts
        query = "SELECT reg_number FROM students WHERE reg_number LIKE 'EDA/%'"
    else:
        return []
    
    cursor.execute(query)
    students = cursor.fetchall()
    cursor.close()
    return [s['reg_number'] for s in students]

def get_grade_table(course_code):
    """Determine which grade table to use for a course"""
    if course_code in ['CS', 'BIT']:
        return 'science_grades'
    else:
        return 'education_grades'

def generate_passing_grade():
    """Generate only passing grades (A, B, C, D) - no F"""
    distribution = {
        'A': 0.40,  # 40% A
        'B': 0.35,  # 35% B
        'C': 0.15,  # 15% C
        'D': 0.10,  # 10% D
        'F': 0.00   # 0% F
    }
    
    grades = list(distribution.keys())
    weights = list(distribution.values())
    grade = random.choices(grades, weights=weights)[0]
    
    # Generate whole number score within the grade range
    if grade == 'A':
        score = random.randint(70, 100)
    elif grade == 'B':
        score = random.randint(60, 69)
    elif grade == 'C':
        score = random.randint(50, 59)
    else:  # D
        score = random.randint(40, 49)
    
    return score, grade

def generate_failing_grade():
    """Generate a failing grade (F) for some units"""
    # 70% chance of F, 30% chance of D (borderline)
    if random.random() < 0.7:
        grade = 'F'
        score = random.randint(0, 39)
    else:
        grade = 'D'
        score = random.randint(40, 49)
    
    return score, grade

def populate_grades_for_student(cursor, reg_number, course_code, units, grade_table, has_failures=False):
    """Populate grades for a single student"""
    records_added = 0
    
    for unit_index, (unit_code, unit_name, year, semester) in enumerate(units):
        if has_failures:
            # For students with failures, make 2-3 units fail
            # Create failures for specific units (hard units)
            hard_units = [2, 5, 8, 12, 15, 18, 22, 25, 28, 32]
            if unit_index in hard_units and random.random() < 0.3:  # 30% chance of fail on hard units
                score, grade = generate_failing_grade()
            else:
                score, grade = generate_passing_grade()
        else:
            # All passing grades
            score, grade = generate_passing_grade()
        
        insert_query = f"""
        INSERT INTO {grade_table} 
        (reg_number, course_code, year, semester, unit_code, unit_name, score, grade, status)
        VALUES (%s, %s, %s, %s, %s, %s, %s, %s, 'completed')
        """
        
        cursor.execute(insert_query, (
            reg_number, course_code, year, semester, 
            unit_code, unit_name, score, grade
        ))
        records_added += 1
    
    return records_added

def clear_existing_data(connection):
    """Clear existing data from grade tables"""
    cursor = connection.cursor()
    
    print("\nClearing existing data from grade tables...")
    
    try:
        cursor.execute("TRUNCATE TABLE science_grades")
        print("  - science_grades table truncated")
    except Exception as e:
        print(f"  - science_grades table could not be truncated: {e}")
    
    try:
        cursor.execute("TRUNCATE TABLE education_grades")
        print("  - education_grades table truncated")
    except Exception as e:
        print(f"  - education_grades table could not be truncated: {e}")
    
    connection.commit()
    cursor.close()
    print("Existing data cleared successfully!")

def main():
    try:
        # Connect to database
        print("Connecting to database...")
        connection = mysql.connector.connect(**db_config)
        print("Connected successfully!")
        
        # Clear existing data
        clear_existing_data(connection)
        
        # Get students by course
        science_students = {
            'CS': get_students_by_course(connection, 'G126'),
            'BIT': get_students_by_course(connection, 'G127')
        }
        
        education_students = {
            'EDS': get_students_by_course(connection, 'EDS'),
            'EDA': get_students_by_course(connection, 'EDA')
        }
        
        # Print summary
        print("\n" + "="*60)
        print("STUDENT COUNT BY COURSE")
        print("="*60)
        print("School of Science and Computing:")
        for course, students in science_students.items():
            print(f"  {COURSE_UNITS[course]['course_name']} ({course}): {len(students)} students")
            print(f"    - Students with failures: {', '.join(FAILED_STUDENTS.get(course, []))}")
        
        print("\nSchool of Education:")
        for course, students in education_students.items():
            print(f"  {COURSE_UNITS[course]['course_name']} ({course}): {len(students)} students")
            print(f"    - Students with failures: {', '.join(FAILED_STUDENTS.get(course, []))}")
        
        # Populate grades for School of Science and Computing
        print("\n" + "="*60)
        print("POPULATING GRADES FOR SCHOOL OF SCIENCE AND COMPUTING")
        print("="*60)
        
        cursor = connection.cursor()
        total_records = 0
        
        for course_code, reg_numbers in science_students.items():
            if course_code not in COURSE_UNITS:
                continue
            
            units = COURSE_UNITS[course_code]['units']
            failed_students_list = FAILED_STUDENTS.get(course_code, [])
            grade_table = get_grade_table(course_code)
            
            print(f"\nProcessing {course_code} ({len(reg_numbers)} students, {len(units)} units each)")
            print(f"Using table: {grade_table}")
            
            for reg_number in reg_numbers:
                has_failures = reg_number in failed_students_list
                records = populate_grades_for_student(cursor, reg_number, course_code, units, grade_table, has_failures)
                total_records += records
                
                status = " HAS FAILURES" if has_failures else " ALL PASSED"
                print(f"  {reg_number}: {records} records inserted - {status}")
                
                if total_records % 500 == 0:
                    connection.commit()
                    print(f"    Committed {total_records} records...")
        
        connection.commit()
        print(f"\n Science grades completed! Total records: {total_records}")
        
        # Populate grades for School of Education
        print("\n" + "="*60)
        print("POPULATING GRADES FOR SCHOOL OF EDUCATION")
        print("="*60)
        
        total_records = 0
        
        for course_code, reg_numbers in education_students.items():
            if course_code not in COURSE_UNITS:
                continue
            
            units = COURSE_UNITS[course_code]['units']
            failed_students_list = FAILED_STUDENTS.get(course_code, [])
            grade_table = get_grade_table(course_code)
            
            print(f"\nProcessing {course_code} ({len(reg_numbers)} students, {len(units)} units each)")
            print(f"Using table: {grade_table}")
            
            for reg_number in reg_numbers:
                has_failures = reg_number in failed_students_list
                records = populate_grades_for_student(cursor, reg_number, course_code, units, grade_table, has_failures)
                total_records += records
                
                status = " HAS FAILURES" if has_failures else " ALL PASSED"
                print(f"  {reg_number}: {records} records inserted - {status}")
                
                if total_records % 500 == 0:
                    connection.commit()
                    print(f"    Committed {total_records} records...")
        
        connection.commit()
        print(f"\n Education grades completed! Total records: {total_records}")
        
        # Final summary
        print("\n" + "="*60)
        print("FINAL SUMMARY")
        print("="*60)
        
        # Verify counts
        cursor.execute("SELECT COUNT(*) FROM science_grades")
        science_count = cursor.fetchone()[0]
        
        cursor.execute("SELECT COUNT(*) FROM education_grades")
        education_count = cursor.fetchone()[0]
        
        print(f"\n Verification:")
        print(f"  science_grades table: {science_count} records")
        print(f"  education_grades table: {education_count} records")
        print(f"  Total grade records: {science_count + education_count}")
        
        # Show students with failures
        print("\n" + "="*60)
        print("STUDENTS WITH FAILED UNITS (2 per course)")
        print("="*60)
        
        for course_code, failed_list in FAILED_STUDENTS.items():
            grade_table = get_grade_table(course_code)
            print(f"\n{course_code} - {COURSE_UNITS[course_code]['course_name']}:")
            for reg in failed_list:
                try:
                    cursor.execute(f"""
                        SELECT COUNT(*) as failed_count 
                        FROM {grade_table} 
                        WHERE reg_number = %s AND grade = 'F'
                    """, (reg,))
                    failed_count = cursor.fetchone()[0]
                    print(f"  {reg}: {failed_count} failed unit(s)")
                except:
                    print(f"  {reg}: Could not retrieve failed count")
        
        cursor.close()
        
    except mysql.connector.Error as err:
        print(f"Database Error: {err}")
    except Exception as e:
        print(f"Error: {e}")
    finally:
        if 'connection' in locals() and connection.is_connected():
            connection.close()
            print("\nDatabase connection closed.")

if __name__ == "__main__":
    main()